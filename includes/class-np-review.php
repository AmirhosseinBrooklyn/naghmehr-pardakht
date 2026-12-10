<?php
/**
 * Reviewer decisions: edit, approve (idempotent), reject.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Review {

	const EDITABLE_STATUSES = array( 'pending', 'needs_review' );

	private static function snapshot( array $r, ?array $items = null ) {
		$snap = array(
			'first_name'  => $r['first_name'],
			'last_name'   => $r['last_name'],
			'phone'       => $r['phone'],
			'email'       => $r['email'],
			'is_overseas' => (int) $r['is_overseas'],
			'amount'      => (int) $r['amount_toman'],
		);
		if ( null !== $items ) {
			$snap['allocations'] = array();
			foreach ( $items as $it ) {
				$snap['allocations'][ (int) $it['product_id'] ] = (int) $it['allocated_toman'];
			}
		}
		return $snap;
	}

	/**
	 * Apply reviewer corrections.
	 *
	 * @param array $in first_name,last_name,phone,email,is_overseas,amount,allocations[product_id]=>amount
	 * @return true|WP_Error  (WP_Error data carries field errors)
	 */
	public static function update( $id, array $in ) {
		$r = NP_Repository::get( $id );
		if ( ! $r ) {
			return new WP_Error( 'np_not_found', 'رسید پیدا نشد.' );
		}
		if ( ! in_array( $r['status'], self::EDITABLE_STATUSES, true ) ) {
			return new WP_Error( 'np_locked', 'این رسید قبلاً تعیین وضعیت شده و قابل ویرایش نیست.' );
		}
		$items = NP_Repository::items( $id );

		list( $c, $errors ) = NP_Validator::validate_customer( $in );
		$amount = NP_Validator::parse_amount( $in['amount'] ?? '' );
		if ( null === $amount || $amount <= 0 ) {
			$errors['amount'] = 'مبلغ واریزی معتبر نیست.';
		}

		$new_items = $items;
		if ( isset( $in['allocations'] ) && is_array( $in['allocations'] ) ) {
			foreach ( $new_items as &$it ) {
				$key = (string) $it['product_id'];
				if ( array_key_exists( $key, $in['allocations'] ) ) {
					$v = NP_Validator::parse_amount( $in['allocations'][ $key ] );
					if ( null === $v ) {
						$errors['allocations'] = 'مقدار تخصیص باید عدد صحیح و غیرمنفی باشد.';
					} else {
						$it['allocated_toman'] = $v;
					}
				}
			}
			unset( $it );
		} elseif ( null !== $amount && (int) $amount !== (int) $r['amount_toman'] ) {
			// Amount changed without explicit allocation: redistribute equally.
			$shares = NP_Allocation::equal_split( $amount, count( $new_items ) );
			foreach ( $new_items as $i => &$it ) {
				$it['allocated_toman'] = $shares[ $i ];
			}
			unset( $it );
		}
		if ( ! $errors ) {
			$sum = array_sum( array_map( 'intval', wp_list_pluck( $new_items, 'allocated_toman' ) ) );
			if ( $sum !== (int) $amount ) {
				$errors['allocations'] = sprintf( 'جمع تخصیص‌ها (%1$s) باید دقیقاً برابر مبلغ واریزی (%2$s) باشد.', NP_Format::toman( $sum ), NP_Format::toman( $amount ) );
			}
		}
		if ( $errors ) {
			return new WP_Error( 'np_invalid', 'لطفاً خطاهای فرم را برطرف کنید.', array( 'fields' => $errors ) );
		}

		$before = self::snapshot( $r, $items );
		NP_Repository::update(
			$id,
			array(
				'first_name'   => $c['first_name'],
				'last_name'    => $c['last_name'],
				'phone'        => $c['phone'],
				'email'        => $c['email'],
				'is_overseas'  => $c['is_overseas'],
				'amount_toman' => (int) $amount,
			)
		);
		NP_Repository::replace_items( $id, $new_items );
		$after = self::snapshot( NP_Repository::get( $id ), NP_Repository::items( $id ) );
		if ( $before !== $after ) {
			NP_Repository::audit( $id, 'edited', $before, $after, 'اطلاعات رسید توسط بررسی‌کننده اصلاح شد.' );
		}
		return true;
	}

	/**
	 * Approve a receipt: account + order, exactly once.
	 *
	 * @return array{order_id:int,user_id:int,already?:bool}|WP_Error
	 */
	public static function approve( $id ) {
		if ( ! function_exists( 'wc_create_order' ) ) {
			return new WP_Error( 'np_no_wc', 'ووکامرس فعال نیست؛ تأیید رسید ممکن نیست.' );
		}
		$token = NP_Repository::claim_for_processing( $id );
		if ( ! $token ) {
			$r = NP_Repository::get( $id );
			if ( ! $r ) {
				return new WP_Error( 'np_not_found', 'رسید پیدا نشد.' );
			}
			if ( 'approved' === $r['status'] ) {
				return array(
					'order_id' => (int) $r['order_id'],
					'user_id'  => (int) $r['user_id'],
					'already'  => true,
				);
			}
			if ( 'processing' === $r['status'] ) {
				return new WP_Error( 'np_busy', 'این رسید هم‌اکنون در حال پردازش است. چند لحظه بعد صفحه را بازخوانی کنید.' );
			}
			return new WP_Error( 'np_state', 'این رسید در وضعیت «' . NP_Format::status_label( $r['status'] ) . '» است و قابل تأیید نیست.' );
		}

		$r     = NP_Repository::get( $id );
		$items = NP_Repository::items( $id );
		$prev  = 'pending'; // Status to fall back to on recoverable errors.

		$flag = static function ( $message ) use ( $id, $token ) {
			NP_Repository::release( $id, $token, 'needs_review', array( 'flag_reason' => $message ) );
			NP_Repository::audit( $id, 'flagged', null, null, $message );
			return new WP_Error( 'np_flagged', $message );
		};

		// 1. Customer data must still be valid (reviewer may have edited it).
		list( , $errors ) = NP_Validator::validate_customer( $r );
		if ( $errors ) {
			NP_Repository::release( $id, $token, $prev );
			return new WP_Error( 'np_invalid', 'اطلاعات مشتری ناقص یا نامعتبر است: ' . implode( ' ', $errors ) );
		}

		// 2. An order may already exist if a previous attempt crashed after creating it.
		$existing_order = NP_Orders::find_existing( $r['receipt_uid'] );

		// 3. Products, prices, allocation and currency.
		$prep = NP_Orders::prepare_lines( $r, $items );
		if ( ! $existing_order && $prep['problems'] ) {
			return $flag( implode( "\n", $prep['problems'] ) );
		}

		// 4. Account association.
		$match = NP_Accounts::match( $r );
		if ( 'conflict' === $match['status'] ) {
			return $flag( $match['message'] );
		}
		$is_new = 'new' === $match['status'];
		if ( $existing_order ) {
			$o       = wc_get_order( $existing_order );
			$is_new  = false;
			$user_id = $o ? (int) $o->get_customer_id() : (int) ( $match['user_id'] ?? 0 );
			$email   = $o ? $o->get_billing_email() : '';
		} elseif ( $is_new ) {
			$created = NP_Accounts::create( $r );
			if ( is_wp_error( $created ) ) {
				return $flag( $created->get_error_message() );
			}
			$user_id = $created['user_id'];
			$email   = $created['email'];
		} else {
			$user_id = (int) $match['user_id'];
			$u       = get_userdata( $user_id );
			$email   = $u ? $u->user_email : '';
		}

		$notes = NP_Accounts::sync_profile( $user_id, $r, $is_new );
		if ( ! $is_new && ! $existing_order ) {
			$pw_note = NP_Accounts::apply_password_to_existing( $user_id, $r );
			if ( $pw_note ) {
				$notes[] = $pw_note;
			}
		}

		// 5. Order.
		if ( $existing_order ) {
			$order_id = $existing_order;
		} else {
			$order_id = NP_Orders::create( $r, $prep['lines'], $user_id, $email );
			if ( is_wp_error( $order_id ) ) {
				if ( $is_new ) {
					// Roll back the account we created moments ago so nothing becomes active
					// without a successful order.
					require_once ABSPATH . 'wp-admin/includes/user.php';
					wp_delete_user( $user_id );
				}
				return $flag( $order_id->get_error_message() );
			}
		}

		// 6. Finalise the receipt. Password hash is no longer needed.
		$now = NP_Format::now_utc();
		NP_Repository::release(
			$id,
			$token,
			'approved',
			array(
				'reviewer_id'     => NP_Portal_Gate::actor_id(),
				'reviewer_label'  => NP_Portal_Gate::actor_label(),
				'decided_at'      => $now,
				'user_id'         => $user_id,
				'account_created' => $is_new ? 1 : 0,
				'order_id'        => $order_id,
				'password_hash'   => null,
				'flag_reason'     => null,
			)
		);
		$price_notes = array();
		foreach ( $prep['lines'] as $line ) {
			if ( $line['price_changed'] ) {
				$price_notes[] = sprintf( 'قیمت «%s» پس از ثبت رسید تغییر کرده بود؛ قیمت فعلی در سفارش ثبت شد.', $line['name'] );
			}
		}
		NP_Repository::audit(
			$id,
			'approved',
			null,
			array(
				'user_id'         => $user_id,
				'account_created' => $is_new,
				'order_id'        => $order_id,
			),
			implode( "\n", array_merge( array( 'رسید تأیید شد.' ), $notes, $price_notes ) ),
			$order_id
		);

		// 7. Notifications never affect the financial decision.
		try {
			NP_Notifier::on_decision( $id, 'approved' );
		} catch ( Throwable $e ) {
			NP_Repository::audit( $id, 'notify_error', null, null, 'خطا در ارسال اعلان تأیید: ' . $e->getMessage() );
		}
		do_action( 'np_receipt_approved', $id, $order_id, $user_id );

		return array(
			'order_id' => $order_id,
			'user_id'  => $user_id,
		);
	}

	/**
	 * @return true|WP_Error
	 */
	public static function reject( $id, $internal_reason, $customer_reason ) {
		$token = NP_Repository::claim_for_processing( $id );
		if ( ! $token ) {
			$r = NP_Repository::get( $id );
			if ( $r && 'rejected' === $r['status'] ) {
				return true;
			}
			return new WP_Error( 'np_state', 'این رسید قابل رد کردن نیست (ممکن است قبلاً تأیید شده باشد).' );
		}
		list( , $link_fields ) = NP_Reject_Link::new_fields(); // Private link for the SMS (no free text in templates).
		NP_Repository::release(
			$id,
			$token,
			'rejected',
			$link_fields + array(
				'reviewer_id'            => NP_Portal_Gate::actor_id(),
				'reviewer_label'         => NP_Portal_Gate::actor_label(),
				'decided_at'             => NP_Format::now_utc(),
				'reject_reason_internal' => $internal_reason,
				'reject_reason_customer' => $customer_reason,
				'password_hash'          => null,
				'password_enc'           => null,
			)
		);
		NP_Repository::audit(
			$id,
			'rejected',
			null,
			array(
				'internal' => $internal_reason,
				'customer' => $customer_reason,
			),
			'رسید رد شد.'
		);
		try {
			NP_Notifier::on_decision( $id, 'rejected' );
		} catch ( Throwable $e ) {
			NP_Repository::audit( $id, 'notify_error', null, null, 'خطا در ارسال اعلان رد: ' . $e->getMessage() );
		}
		do_action( 'np_receipt_rejected', $id );
		return true;
	}
}

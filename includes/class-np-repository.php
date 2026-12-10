<?php
/**
 * Database access for receipts, items, audit log and notification records.
 * Every query goes through $wpdb->prepare() or $wpdb->insert()/update().
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Repository {

	private static function t( $name ) {
		$t = NP_Installer::tables();
		return $t[ $name ];
	}

	/* ---------------------------------------------------------------- Receipts */

	public static function generate_uid() {
		global $wpdb;
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$uid = 'NP';
			for ( $i = 0; $i < 8; $i++ ) {
				$uid .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'receipts' ) . ' WHERE receipt_uid = %s', $uid ) ); // phpcs:ignore
		} while ( $exists );
		return $uid;
	}

	/**
	 * Insert a receipt together with its items in a transaction.
	 *
	 * @return int|WP_Error receipt id
	 */
	public static function insert_receipt( array $receipt, array $items ) {
		global $wpdb;
		$now                      = NP_Format::now_utc();
		$receipt['submitted_at']  = $receipt['submitted_at'] ?? $now;
		$receipt['updated_at']    = $now;
		$wpdb->query( 'START TRANSACTION' );
		$ok = $wpdb->insert( self::t( 'receipts' ), $receipt );
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'np_db', 'ذخیره رسید با خطا مواجه شد.' );
		}
		$id = (int) $wpdb->insert_id;
		if ( ! self::replace_items( $id, $items ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'np_db', 'ذخیره اقلام رسید با خطا مواجه شد.' );
		}
		$wpdb->query( 'COMMIT' );
		return $id;
	}

	public static function replace_items( $receipt_id, array $items ) {
		global $wpdb;
		$wpdb->delete( self::t( 'items' ), array( 'receipt_id' => (int) $receipt_id ), array( '%d' ) );
		$i = 0;
		foreach ( $items as $item ) {
			$ok = $wpdb->insert(
				self::t( 'items' ),
				array(
					'receipt_id'      => (int) $receipt_id,
					'product_id'      => (int) $item['product_id'],
					'product_name'    => (string) $item['product_name'],
					'price_toman'     => (int) $item['price_toman'],
					'allocated_toman' => (int) $item['allocated_toman'],
					'sort_order'      => $i++,
				),
				array( '%d', '%d', '%s', '%d', '%d', '%d' )
			);
			if ( ! $ok ) {
				return false;
			}
		}
		return true;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'receipts' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore
		return $row ? $row : null;
	}

	public static function get_by_uid( $uid ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'receipts' ) . ' WHERE receipt_uid = %s', (string) $uid ), ARRAY_A ); // phpcs:ignore
		return $row ? $row : null;
	}

	public static function items( $receipt_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'items' ) . ' WHERE receipt_id = %d ORDER BY sort_order ASC, id ASC', (int) $receipt_id ), ARRAY_A ); // phpcs:ignore
	}

	public static function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = NP_Format::now_utc();
		return false !== $wpdb->update( self::t( 'receipts' ), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Atomically claim a receipt for approval processing. Only one request can win.
	 *
	 * @return string|false lock token
	 */
	public static function claim_for_processing( $id ) {
		global $wpdb;
		$token = bin2hex( random_bytes( 16 ) );
		$now   = NP_Format::now_utc();
		$stale = gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS );
		$rows  = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::t( 'receipts' ) . " SET status = 'processing', lock_token = %s, locked_at = %s, updated_at = %s
				 WHERE id = %d AND ( status IN ('pending','needs_review') OR ( status = 'processing' AND locked_at < %s ) )", // phpcs:ignore
				$token,
				$now,
				$now,
				(int) $id,
				$stale
			)
		);
		return 1 === (int) $rows ? $token : false;
	}

	/** Release a processing lock, restoring a non-final status. */
	public static function release( $id, $token, $status, array $extra = array() ) {
		global $wpdb;
		$data = array_merge(
			$extra,
			array(
				'status'     => $status,
				'lock_token' => null,
				'locked_at'  => null,
				'updated_at' => NP_Format::now_utc(),
			)
		);
		return false !== $wpdb->update( self::t( 'receipts' ), $data, array( 'id' => (int) $id, 'lock_token' => $token ) );
	}

	/**
	 * Paginated, filtered receipt list for the reviewer portal.
	 *
	 * @return array{rows:array,total:int}
	 */
	public static function search( array $f, $page = 1, $per_page = 15 ) {
		global $wpdb;
		list( $where, $args ) = self::build_where( $f );
		$r     = self::t( 'receipts' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE $where", $args ) ); // phpcs:ignore
		$off   = max( 0, ( (int) $page - 1 ) * (int) $per_page );
		$order = ! empty( $f['decided_only'] ) || in_array( $f['status'] ?? '', array( 'approved', 'rejected' ), true ) ? 'decided_at DESC, id DESC' : 'submitted_at DESC, id DESC';
		$sql   = "SELECT id, receipt_uid, status, first_name, last_name, phone, email, is_overseas, amount_toman, submitted_at, reviewer_id, reviewer_label, decided_at, order_id, flag_reason, image_path
		          FROM $r WHERE $where ORDER BY $order LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( (int) $per_page, $off ) ) ), ARRAY_A ); // phpcs:ignore
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Shared WHERE builder for list + analytics filters.
	 *
	 * @return array{0:string,1:array}
	 */
	public static function build_where( array $f, $alias = '' ) {
		global $wpdb;
		$p     = $alias ? $alias . '.' : '';
		$where = array( '1 = %d' );
		$args  = array( 1 );
		if ( ! empty( $f['status'] ) && array_key_exists( $f['status'], NP_Format::status_labels() ) ) {
			$where[] = "{$p}status = %s";
			$args[]  = $f['status'];
		}
		if ( ! empty( $f['decided_only'] ) ) {
			$where[] = "{$p}status IN ('approved','rejected')";
		}
		if ( ! empty( $f['date_from'] ) ) {
			$where[] = "{$p}submitted_at >= %s";
			$args[]  = self::local_date_to_utc( $f['date_from'], false );
		}
		if ( ! empty( $f['date_to'] ) ) {
			$where[] = "{$p}submitted_at <= %s";
			$args[]  = self::local_date_to_utc( $f['date_to'], true );
		}
		if ( ! empty( $f['reviewer_id'] ) ) {
			$where[] = "{$p}reviewer_id = %d";
			$args[]  = (int) $f['reviewer_id'];
		}
		if ( isset( $f['amount_min'] ) && '' !== $f['amount_min'] && null !== $f['amount_min'] ) {
			$where[] = "{$p}amount_toman >= %d";
			$args[]  = (int) $f['amount_min'];
		}
		if ( isset( $f['amount_max'] ) && '' !== $f['amount_max'] && null !== $f['amount_max'] ) {
			$where[] = "{$p}amount_toman <= %d";
			$args[]  = (int) $f['amount_max'];
		}
		if ( ! empty( $f['product_id'] ) ) {
			$where[] = "{$p}id IN (SELECT receipt_id FROM " . self::t( 'items' ) . ' WHERE product_id = %d)';
			$args[]  = (int) $f['product_id'];
		}
		if ( ! empty( $f['search'] ) ) {
			$s       = NP_Validator::normalize_digits( $f['search'] );
			$like    = '%' . $wpdb->esc_like( $s ) . '%';
			$where[] = "({$p}receipt_uid LIKE %s OR {$p}phone LIKE %s OR {$p}email LIKE %s OR CONCAT({$p}first_name,' ',{$p}last_name) LIKE %s)";
			array_push( $args, $like, $like, $like, $like );
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/** Site-local Y-m-d (start or end of day) => UTC datetime string. */
	private static function local_date_to_utc( $ymd, $end ) {
		try {
			$dt = new DateTime( $ymd . ( $end ? ' 23:59:59' : ' 00:00:00' ), wp_timezone() );
			$dt->setTimezone( new DateTimeZone( 'UTC' ) );
			return $dt->format( 'Y-m-d H:i:s' );
		} catch ( Exception $e ) {
			return $end ? '9999-12-31 23:59:59' : '1970-01-01 00:00:00';
		}
	}

	/** Recent submission from same phone/email with same amount (duplicate guard). */
	public static function recent_duplicate( $phone, $email, $amount, $minutes = 15 ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - $minutes * MINUTE_IN_SECONDS );
		$r     = self::t( 'receipts' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM $r WHERE submitted_at >= %s AND amount_toman = %d AND ( (phone <> '' AND phone = %s) OR (email <> '' AND email = %s) ) LIMIT 1", // phpcs:ignore
				$since,
				(int) $amount,
				(string) $phone,
				(string) $email
			)
		);
	}

	/**
	 * Permanently delete one receipt and everything that belongs to it: line items, image
	 * file, rejection link, audit trail and notification logs. WooCommerce orders and user
	 * accounts are financial/customer records and are kept; only their link to the receipt
	 * is removed. A single anonymous audit row (receipt 0) records who deleted which ID.
	 *
	 * @return true|WP_Error
	 */
	public static function hard_delete( $id ) {
		global $wpdb;
		$r = self::get( $id );
		if ( ! $r ) {
			return new WP_Error( 'np_not_found', 'رسید پیدا نشد.' );
		}
		if ( 'processing' === $r['status'] ) {
			return new WP_Error( 'np_busy', 'این رسید در حال پردازش است. چند لحظه بعد دوباره تلاش کنید.' );
		}
		if ( ! empty( $r['image_path'] ) && empty( $r['image_deleted_at'] ) ) {
			NP_Storage::delete( $r['image_path'] );
		}
		if ( ! empty( $r['order_id'] ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $r['order_id'] );
			if ( $order ) {
				$order->delete_meta_data( NP_Orders::META_UID );
				$order->delete_meta_data( NP_Orders::META_ID );
				$order->add_order_note( 'رسید ' . $r['receipt_uid'] . ' در نغمه‌پرداخت برای همیشه حذف شد. این سفارش بدون تغییر باقی ماند.' );
				$order->save();
			}
		}
		if ( ! empty( $r['user_id'] ) && get_user_meta( (int) $r['user_id'], '_np_created_by_receipt', true ) === $r['receipt_uid'] ) {
			delete_user_meta( (int) $r['user_id'], '_np_created_by_receipt' );
		}
		$wpdb->delete( self::t( 'items' ), array( 'receipt_id' => (int) $id ), array( '%d' ) );
		$wpdb->delete( self::t( 'audit' ), array( 'receipt_id' => (int) $id ), array( '%d' ) );
		$wpdb->delete( self::t( 'notifications' ), array( 'receipt_id' => (int) $id ), array( '%d' ) );
		$deleted = $wpdb->delete( self::t( 'receipts' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( ! $deleted ) {
			return new WP_Error( 'np_db', 'حذف از پایگاه داده انجام نشد.' );
		}
		self::audit( 0, 'hard_delete', null, array( 'receipt_uid' => $r['receipt_uid'], 'order_id' => $r['order_id'] ? (int) $r['order_id'] : null ), 'رسید ' . $r['receipt_uid'] . ' برای همیشه حذف شد.' );
		do_action( 'np_receipt_hard_deleted', (int) $id, $r['receipt_uid'] );
		return true;
	}

	/* ---------------------------------------------------------------- Audit */

	public static function audit( $receipt_id, $action, $before = null, $after = null, $note = '', $order_id = null ) {
		global $wpdb;
		$wpdb->insert(
			self::t( 'audit' ),
			array(
				'receipt_id'  => (int) $receipt_id,
				'action'      => substr( (string) $action, 0, 40 ),
				'actor_id'    => NP_Portal_Gate::actor_id(),
				'actor_label' => NP_Portal_Gate::actor_label(),
				'before_data' => null === $before ? null : wp_json_encode( $before, JSON_UNESCAPED_UNICODE ),
				'after_data'  => null === $after ? null : wp_json_encode( $after, JSON_UNESCAPED_UNICODE ),
				'note'        => (string) $note,
				'order_id'    => $order_id ? (int) $order_id : null,
				'ip_hash'     => NP_Rate_Limiter::ip_hash(),
				'created_at'  => NP_Format::now_utc(),
			)
		);
	}

	public static function audit_for( $receipt_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'audit' ) . ' WHERE receipt_id = %d ORDER BY id ASC', (int) $receipt_id ), ARRAY_A ); // phpcs:ignore
	}

	/* ---------------------------------------------------------------- Notifications */

	public static function log_notification( $receipt_id, $channel, $event, $recipient, array $result ) {
		global $wpdb;
		$now = NP_Format::now_utc();
		$wpdb->insert(
			self::t( 'notifications' ),
			array(
				'receipt_id'          => (int) $receipt_id,
				'channel'             => $channel,
				'event'               => $event,
				'recipient'           => substr( (string) $recipient, 0, 190 ),
				'status'              => ! empty( $result['success'] ) ? 'sent' : ( ! empty( $result['skipped'] ) ? 'skipped' : 'failed' ),
				'provider_message_id' => isset( $result['message_id'] ) ? substr( (string) $result['message_id'], 0, 64 ) : null,
				'provider_status'     => isset( $result['provider_status'] ) ? substr( (string) $result['provider_status'], 0, 64 ) : null,
				'error_code'          => isset( $result['code'] ) ? substr( (string) $result['code'], 0, 30 ) : null,
				'error_message'       => isset( $result['message'] ) ? (string) $result['message'] : null,
				'attempts'            => 1,
				'created_at'          => $now,
				'updated_at'          => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update_notification( $id, array $result ) {
		global $wpdb;
		$t = self::t( 'notifications' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $t SET status = %s, provider_message_id = %s, provider_status = %s, error_code = %s, error_message = %s, attempts = attempts + 1, updated_at = %s WHERE id = %d", // phpcs:ignore
				! empty( $result['success'] ) ? 'sent' : 'failed',
				(string) ( $result['message_id'] ?? '' ),
				(string) ( $result['provider_status'] ?? '' ),
				(string) ( $result['code'] ?? '' ),
				(string) ( $result['message'] ?? '' ),
				NP_Format::now_utc(),
				(int) $id
			)
		);
	}

	public static function notifications_for( $receipt_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'notifications' ) . ' WHERE receipt_id = %d ORDER BY id ASC', (int) $receipt_id ), ARRAY_A ); // phpcs:ignore
	}

	public static function get_notification( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'notifications' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore
	}
}

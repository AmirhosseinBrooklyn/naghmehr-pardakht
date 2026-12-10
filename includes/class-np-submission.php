<?php
/**
 * Public receipt submission: validation, image storage, persistence and notifications.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Submission {

	const NONCE_ACTION = 'np_submit_receipt';
	const MIN_FILL_SECONDS = 3;

	/** Signed form timestamp (bot speed check), independent of page caching of nonces. */
	public static function form_token() {
		$ts = time();
		return $ts . '.' . substr( hash_hmac( 'sha256', 'np_form|' . $ts, wp_salt( 'nonce' ) ), 0, 20 );
	}

	private static function check_form_token( $token ) {
		if ( ! preg_match( '/^(\d{10})\.([a-f0-9]{20})$/', (string) $token, $m ) ) {
			return false;
		}
		$expected = substr( hash_hmac( 'sha256', 'np_form|' . $m[1], wp_salt( 'nonce' ) ), 0, 20 );
		if ( ! hash_equals( $expected, $m[2] ) ) {
			return false;
		}
		$age = time() - (int) $m[1];
		return $age >= self::MIN_FILL_SECONDS && $age <= DAY_IN_SECONDS;
	}

	/**
	 * Validate the posted form fields (without the file). Used for server-side validation.
	 *
	 * @return array{0:array,1:array} clean data, errors (field => message)
	 */
	public static function validate_fields( array $post ) {
		list( $customer, $errors ) = NP_Validator::validate_customer(
			array(
				'first_name'  => $post['first_name'] ?? '',
				'last_name'   => $post['last_name'] ?? '',
				'phone'       => $post['phone'] ?? '',
				'email'       => $post['email'] ?? '',
				'is_overseas' => $post['is_overseas'] ?? '',
			)
		);

		$amount = NP_Validator::parse_amount( $post['amount'] ?? '' );
		$min    = (int) NP_Settings::get( 'min_amount', 10000 );
		$max    = (int) NP_Settings::get( 'max_amount', 5000000000 );
		if ( null === $amount || '' === trim( (string) ( $post['amount'] ?? '' ) ) ) {
			$errors['amount'] = 'لطفاً مبلغ واریزی را به تومان و فقط با رقم وارد کنید.';
		} elseif ( $amount < $min ) {
			$errors['amount'] = sprintf( 'مبلغ واریزی نمی‌تواند کمتر از %s باشد.', NP_Format::toman( $min ) );
		} elseif ( $amount > $max ) {
			$errors['amount'] = sprintf( 'مبلغ واریزی نمی‌تواند بیشتر از %s باشد.', NP_Format::toman( $max ) );
		}

		$visible  = array();
		foreach ( NP_Products::visible_for_form( false ) as $p ) { // Real prices: a hidden display price must not change what is recorded.
			$visible[ $p['id'] ] = $p;
		}
		$selected = array();
		$raw      = isset( $post['products'] ) ? (array) $post['products'] : array();
		foreach ( $raw as $pid ) {
			$pid = absint( $pid );
			if ( isset( $visible[ $pid ] ) ) {
				$selected[ $pid ] = $visible[ $pid ];
			} elseif ( $pid ) {
				$errors['products'] = 'یکی از دوره‌های انتخاب‌شده در دسترس نیست. لطفاً صفحه را بازخوانی کنید.';
			}
		}
		if ( empty( $selected ) && empty( $errors['products'] ) ) {
			$errors['products'] = 'لطفاً حداقل یک دوره را انتخاب کنید.';
		}
		if ( count( $selected ) > 20 ) {
			$errors['products'] = 'تعداد دوره‌های انتخاب‌شده بیش از حد مجاز است.';
		}

		$password = isset( $post['password'] ) ? (string) $post['password'] : ''; // $post is already unslashed by the caller.
		$pw_err   = NP_Validator::password_error( $password, NP_Settings::sms_sends_password() );
		if ( $pw_err ) {
			$errors['password'] = $pw_err;
		}

		$clean = array_merge(
			$customer,
			array(
				'amount'   => (int) $amount,
				'products' => array_values( $selected ),
				'password' => $password,
			)
		);
		return array( $clean, $errors );
	}

	/**
	 * Handle a full submission.
	 *
	 * @return array{success:bool,errors?:array,message?:string,receipt_uid?:string}
	 */
	public static function handle( array $post, $file ) {
		if ( ! function_exists( 'WC' ) ) {
			return self::fail( array( 'form' => 'سیستم فروشگاه در حال حاضر در دسترس نیست. لطفاً بعداً تلاش کنید.' ) );
		}
		$nonce = isset( $post['_np_nonce'] ) ? sanitize_text_field( $post['_np_nonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return self::fail( array( 'form' => 'نشست فرم منقضی شده است. لطفاً صفحه را بازخوانی و دوباره تلاش کنید.' ) );
		}
		// Honeypot: real users never see or fill this field.
		if ( ! empty( $post['np_website'] ) ) {
			return self::fail( array( 'form' => 'ارسال فرم پذیرفته نشد.' ) );
		}
		if ( ! self::check_form_token( $post['_np_ts'] ?? '' ) ) {
			return self::fail( array( 'form' => 'ارسال فرم بیش از حد سریع یا منقضی بود. لطفاً چند ثانیه صبر کنید و دوباره ارسال کنید.' ) );
		}
		$limit = (int) NP_Settings::get( 'rate_limit_per_hour', 6 );
		if ( ! NP_Rate_Limiter::hit( 'submit|' . NP_Rate_Limiter::ip_hash(), $limit, HOUR_IN_SECONDS ) ) {
			return self::fail( array( 'form' => 'تعداد ارسال‌های شما بیش از حد مجاز است. لطفاً یک ساعت دیگر تلاش کنید.' ) );
		}

		list( $data, $errors ) = self::validate_fields( $post );
		if ( $errors ) {
			return self::fail( $errors );
		}

		$ident = $data['phone'] ? $data['phone'] : $data['email'];
		if ( ! NP_Rate_Limiter::hit( 'submit_ident|' . $ident, 4, HOUR_IN_SECONDS ) ) {
			return self::fail( array( 'form' => 'برای این شماره یا ایمیل در یک ساعت گذشته رسیدهای متعددی ثبت شده است. لطفاً بعداً تلاش کنید.' ) );
		}
		if ( NP_Repository::recent_duplicate( $data['phone'], $data['email'], $data['amount'] ) ) {
			return self::fail( array( 'form' => 'رسیدی با همین مبلغ و مشخصات به‌تازگی ثبت شده و در انتظار بررسی است. نیازی به ارسال دوباره نیست.' ) );
		}

		$stored = NP_Storage::store_upload( $file );
		if ( is_wp_error( $stored ) ) {
			return self::fail( array( 'receipt' => $stored->get_error_message() ) );
		}

		$shares = NP_Allocation::equal_split( $data['amount'], count( $data['products'] ) );
		$items  = array();
		foreach ( $data['products'] as $i => $p ) {
			$items[] = array(
				'product_id'      => $p['id'],
				'product_name'    => $p['name'],
				'price_toman'     => $p['price_toman'],
				'allocated_toman' => $shares[ $i ],
			);
		}

		$uid = NP_Repository::generate_uid();
		$id  = NP_Repository::insert_receipt(
			array(
				'receipt_uid'   => $uid,
				'status'        => 'pending',
				'first_name'    => $data['first_name'],
				'last_name'     => $data['last_name'],
				'phone'         => $data['phone'],
				'email'         => $data['email'],
				'is_overseas'   => $data['is_overseas'],
				'amount_toman'  => $data['amount'],
				// Only a WordPress password hash is stored, never the plaintext.
				'password_hash' => wp_hash_password( $data['password'] ),
				// Encrypted copy (see NP_Crypto) for applying to existing accounts and notifications.
				'password_enc'  => NP_Crypto::encrypt( $data['password'] ),
				'image_path'    => $stored['path'],
				'image_mime'    => $stored['mime'],
				'image_bytes'   => $stored['bytes'],
				'image_orig_bytes' => isset( $stored['orig_bytes'] ) ? (int) $stored['orig_bytes'] : null,
				'ip_hash'       => NP_Rate_Limiter::ip_hash(),
			),
			$items
		);
		if ( is_wp_error( $id ) ) {
			NP_Storage::delete( $stored['path'] );
			return self::fail( array( 'form' => $id->get_error_message() ) );
		}

		NP_Repository::audit(
			$id,
			'submitted',
			null,
			array(
				'amount'   => $data['amount'],
				'products' => wp_list_pluck( $items, 'product_id' ),
			),
			'رسید توسط مشتری ثبت شد.'
		);

		// Notifications must never break a stored submission.
		try {
			NP_Notifier::on_submitted( $id );
		} catch ( Throwable $e ) {
			NP_Repository::audit( $id, 'notify_error', null, null, 'خطا در ارسال اعلان ثبت رسید.' );
		}

		do_action( 'np_receipt_submitted', $id, $uid );

		return array(
			'success'     => true,
			'receipt_uid' => $uid,
		);
	}

	private static function fail( array $errors ) {
		return array(
			'success' => false,
			'errors'  => $errors,
		);
	}
}

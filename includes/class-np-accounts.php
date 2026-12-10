<?php
/**
 * Customer account matching and provisioning.
 *
 * New accounts are created only after a receipt is approved, so no account exists (and
 * nothing can be accessed) while a receipt is pending. The password the customer chose
 * is kept until then only as a WordPress password hash and is injected into the new user
 * row through the core 'wp_pre_insert_user_data' filter; plaintext is never stored.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Accounts {

	/** @var string|null Hash to inject on the next wp_insert_user() call. */
	private static $pending_hash = null;

	/** All phone formats that may identify the same mobile number. */
	private static function phone_variants( $phone ) {
		$core = substr( $phone, 1 ); // 9xxxxxxxxx
		return array( $phone, '98' . $core, '+98' . $core, '0098' . $core, $core );
	}

	/** User IDs whose login, billing_phone or hodhod_phone matches the mobile number. */
	public static function users_by_phone( $phone ) {
		if ( ! NP_Validator::is_valid_mobile( $phone ) ) {
			return array();
		}
		$ids      = array();
		$variants = self::phone_variants( $phone );
		foreach ( $variants as $v ) {
			$u = get_user_by( 'login', $v );
			if ( $u ) {
				$ids[] = (int) $u->ID;
			}
		}
		$q = new WP_User_Query(
			array(
				'fields'     => 'ID',
				'number'     => 10,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'     => 'billing_phone',
						'value'   => $variants,
						'compare' => 'IN',
					),
					array(
						'key'     => 'hodhod_phone',
						'value'   => $variants,
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $q->get_results() as $id ) {
			$ids[] = (int) $id;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Find the account a receipt belongs to.
	 *
	 * @return array{status:string,user_id?:int,message?:string} status: existing|new|conflict
	 */
	public static function match( array $receipt ) {
		$by_phone = $receipt['phone'] ? self::users_by_phone( $receipt['phone'] ) : array();
		$by_email = 0;
		if ( $receipt['email'] ) {
			$u        = get_user_by( 'email', $receipt['email'] );
			$by_email = $u ? (int) $u->ID : 0;
		}

		if ( count( $by_phone ) > 1 ) {
			return array(
				'status'  => 'conflict',
				'message' => sprintf( 'شماره موبایل %s به چند حساب کاربری مختلف (%s) متصل است. لطفاً حساب صحیح را به‌صورت دستی بررسی کنید.', $receipt['phone'], implode( '، ', array_map( 'strval', $by_phone ) ) ),
			);
		}
		$phone_uid = $by_phone ? $by_phone[0] : 0;
		if ( $phone_uid && $by_email && $phone_uid !== $by_email ) {
			return array(
				'status'  => 'conflict',
				'message' => sprintf( 'شماره موبایل به حساب #%1$d و ایمیل به حساب دیگری (#%2$d) تعلق دارد. برای جلوگیری از اتصال اشتباه، رسید برای بررسی دستی علامت‌گذاری شد.', $phone_uid, $by_email ),
			);
		}
		$uid = $phone_uid ? $phone_uid : $by_email;
		if ( $uid ) {
			return array(
				'status'  => 'existing',
				'user_id' => $uid,
			);
		}
		return array( 'status' => 'new' );
	}

	/** Cryptographically random numeric string of $len digits whose first digit is in $first. */
	private static function random_digits( $len, $first = '123456789' ) {
		$s = $first[ random_int( 0, strlen( $first ) - 1 ) ];
		for ( $i = 1; $i < $len; $i++ ) {
			$s .= (string) random_int( 0, 9 );
		}
		return $s;
	}

	public static function unique_username( array $receipt ) {
		if ( $receipt['phone'] && ! username_exists( $receipt['phone'] ) ) {
			return $receipt['phone'];
		}
		// Overseas customers (or a taken phone login): random 11-digit numeric username.
		for ( $i = 0; $i < 50; $i++ ) {
			$candidate = self::random_digits( 11 );
			if ( ! username_exists( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/** Domain for placeholder emails: the setting, or this site's own domain when left empty. */
	public static function fallback_domain() {
		$domain = strtolower( trim( (string) NP_Settings::get( 'fallback_email_domain', '' ) ) );
		if ( '' === $domain ) {
			$domain = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$domain = preg_replace( '/^www\./', '', $domain );
		}
		return '' !== $domain && false !== strpos( $domain, '.' ) ? $domain : 'example.com';
	}

	/** Fallback email "09xxxxxxxxx@domain" using the mobile or a unique generated 09-identifier. */
	public static function fallback_email( array $receipt ) {
		$domain = self::fallback_domain();
		if ( $receipt['phone'] ) {
			$email = $receipt['phone'] . '@' . $domain;
			if ( ! email_exists( $email ) ) {
				return $email;
			}
		}
		for ( $i = 0; $i < 50; $i++ ) {
			$email = '09' . self::random_digits( 9, '0123456789' ) . '@' . $domain;
			if ( ! email_exists( $email ) && ! username_exists( strstr( $email, '@', true ) ) ) {
				return $email;
			}
		}
		return '';
	}

	public static function is_fallback_email( $email ) {
		$domain = preg_quote( self::fallback_domain(), '/' );
		return (bool) preg_match( '/^09\d{9}@' . $domain . '$/i', (string) $email );
	}

	/** Filter callback: replace the hash WordPress generated with the customer's stored hash. */
	public static function inject_hash( $data, $update ) {
		if ( ! $update && null !== self::$pending_hash && isset( $data['user_pass'] ) ) {
			$data['user_pass']  = self::$pending_hash;
			self::$pending_hash = null;
		}
		return $data;
	}

	/**
	 * Set the customer's newly chosen password on an existing account (site owner's policy).
	 * Never applied to staff accounts (anyone who can edit posts, manage the shop or review receipts).
	 *
	 * @return string audit note
	 */
	public static function apply_password_to_existing( $user_id, array $receipt ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		if ( $user->has_cap( 'edit_posts' ) || $user->has_cap( 'manage_woocommerce' ) || $user->has_cap( NP_CAP_REVIEW ) || $user->has_cap( 'list_users' ) ) {
			return 'حساب موجود متعلق به کارکنان سایت است؛ برای امنیت، رمز عبور آن تغییر داده نشد.';
		}
		$plain = NP_Crypto::decrypt( $receipt['password_enc'] ?? null );
		if ( null === $plain || '' === $plain ) {
			return 'رمز عبور جدید مشتری در دسترس نبود (رسید نسخه قدیمی)؛ رمز حساب موجود تغییری نکرد.';
		}
		wp_set_password( $plain, $user_id );
		return 'رمز عبور حساب موجود به رمز جدید انتخاب‌شده توسط مشتری تغییر کرد.';
	}

	/**
	 * Create a new customer account for an approved receipt.
	 *
	 * @return array{user_id:int,email:string,username:string}|WP_Error
	 */
	public static function create( array $receipt ) {
		$username = self::unique_username( $receipt );
		$email    = $receipt['email'] ? $receipt['email'] : self::fallback_email( $receipt );
		if ( '' === $username || '' === $email ) {
			return new WP_Error( 'np_account', 'ساخت نام کاربری یا ایمیل یکتا ممکن نشد.' );
		}
		if ( email_exists( $email ) ) {
			return new WP_Error( 'np_account', 'ایمیل مشتری به حساب دیگری تعلق دارد.' );
		}

		$hash = (string) $receipt['password_hash'];
		if ( '' === $hash ) {
			return new WP_Error( 'np_account', 'رمز عبور انتخابی مشتری در دسترس نیست؛ امکان ساخت حساب جدید وجود ندارد.' );
		}

		self::$pending_hash = $hash;
		add_filter( 'wp_pre_insert_user_data', array( __CLASS__, 'inject_hash' ), 10, 2 );
		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				// Random throw-away value; replaced by the stored hash in inject_hash().
				'user_pass'    => wp_generate_password( 32, true, true ),
				'first_name'   => $receipt['first_name'],
				'last_name'    => $receipt['last_name'],
				'display_name' => trim( $receipt['first_name'] . ' ' . $receipt['last_name'] ),
				'role'         => 'customer',
			)
		);
		remove_filter( 'wp_pre_insert_user_data', array( __CLASS__, 'inject_hash' ), 10 );
		self::$pending_hash = null;

		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'np_account', 'ساخت حساب کاربری ناموفق بود: ' . $user_id->get_error_message() );
		}
		update_user_meta( $user_id, '_np_created_by_receipt', $receipt['receipt_uid'] );

		return array(
			'user_id'  => (int) $user_id,
			'email'    => $email,
			'username' => $username,
		);
	}

	/**
	 * Update customer profile + WooCommerce billing data without touching unrelated meta or
	 * the password. For existing accounts, values are only filled in when empty, except the
	 * fields the customer just verified (names, billing name).
	 */
	public static function sync_profile( $user_id, array $receipt, $is_new ) {
		$customer = new WC_Customer( $user_id );
		$notes    = array();

		$customer->set_first_name( $receipt['first_name'] );
		$customer->set_last_name( $receipt['last_name'] );
		$customer->set_billing_first_name( $receipt['first_name'] );
		$customer->set_billing_last_name( $receipt['last_name'] );

		$account_email = $customer->get_email();
		if ( ! $is_new && $receipt['email'] && strtolower( $account_email ) !== $receipt['email'] ) {
			// Only replace a generated placeholder address, and only if the real one is free.
			if ( self::is_fallback_email( $account_email ) && ! email_exists( $receipt['email'] ) ) {
				$customer->set_email( $receipt['email'] );
				$account_email = $receipt['email'];
				$notes[]       = 'ایمیل جایگزین حساب با ایمیل واقعی مشتری به‌روزرسانی شد.';
			} else {
				$notes[] = 'ایمیل واردشده با ایمیل حساب موجود متفاوت است و تغییری داده نشد.';
			}
		}
		if ( ! $customer->get_billing_email() || $is_new ) {
			$customer->set_billing_email( $account_email );
		}
		if ( ! $receipt['is_overseas'] && ! $customer->get_billing_country() ) {
			$customer->set_billing_country( 'IR' );
		}

		if ( $receipt['phone'] ) {
			$billing = (string) $customer->get_billing_phone();
			if ( '' === $billing || $is_new ) {
				$customer->set_billing_phone( $receipt['phone'] );
			} elseif ( NP_Validator::normalize_phone( $billing ) !== $receipt['phone'] ) {
				$notes[] = 'شماره تلفن صورتحساب حساب موجود متفاوت بود و تغییری داده نشد.';
			}
		}
		$customer->save();

		if ( $receipt['phone'] ) {
			$hodhod   = NP_Validator::to_hodhod_format( $receipt['phone'] );
			$existing = (string) get_user_meta( $user_id, 'hodhod_phone', true );
			if ( '' === $existing || $is_new ) {
				update_user_meta( $user_id, 'hodhod_phone', $hodhod );
			} elseif ( $existing !== $hodhod ) {
				$notes[] = 'فیلد hodhod_phone حساب موجود مقدار دیگری داشت و برای جلوگیری از اختلال در ورود تغییری داده نشد.';
			}
		}

		$user = get_userdata( $user_id );
		if ( $user && ! array_intersect( array( 'customer', 'administrator', 'shop_manager', 'editor', 'author', NP_ROLE_REVIEWER ), (array) $user->roles ) ) {
			$user->add_role( 'customer' );
		}
		return $notes;
	}
}

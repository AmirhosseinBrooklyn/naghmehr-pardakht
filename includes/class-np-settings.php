<?php
/**
 * Settings storage, defaults and sanitization.
 *
 * Secrets (API keys / bot tokens) are stored in a non-autoloaded option and are never
 * printed back to HTML: the admin form shows a masked placeholder and an empty field
 * means "keep the current value".
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Settings {

	const OPTION         = 'np_settings';
	const SECRET_FIELDS  = array( 'kavenegar_api_key', 'telegram_bot_token' );
	const TOKEN_NAMES    = array( 'token', 'token2', 'token3', 'token10', 'token20' );
	const ALLOWED_STATUS = array( 'completed', 'processing', 'on-hold', 'pending' );

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			// Bank.
			'bank_name'               => '',
			'card_number'             => '',
			'iban'                    => '',
			'account_holder'          => '',
			'bank_logo_id'            => 0,
			'account_description'     => '',
			'iban_threshold'          => 15000000,
			'show_card_and_iban'      => 0, // Show the IBAN under the card number, with its own copy button.
			// Products (order of this list = display order).
			'visible_products'        => array(),
			'product_overrides'       => array(), // id => [name, image_id, price].
			'hide_prices'             => 0,       // Global: hide course prices on the customer form.
			// Form.
			'max_upload_mb'           => 10,
			'min_amount'              => 10000,
			'max_amount'              => 5000000000,
			'form_title'              => 'ثبت رسید پرداخت کارت‌به‌کارت',
			'form_intro'              => 'مبلغ را به حساب زیر واریز کنید و سپس تصویر رسید را همراه با اطلاعات خود ثبت کنید.',
			// Retention.
			'retention_days'          => 90,
			'retention_undecided'     => 0,
			'reject_link_days'        => 90,
			'support_url'             => '',
			'hard_delete_enabled'     => 0,
			// Kavenegar.
			'kavenegar_api_key'       => '',
			'kavenegar_approve_tpl'   => '',
			'kavenegar_reject_tpl'    => '',
			'kavenegar_tokens_approve' => array(
				'token'   => 'receipt_uid',
				'token2'  => 'order_id',
				'token3'  => '',
				'token10' => 'first_name',
				'token20' => 'product_names',
			),
			'kavenegar_tokens_reject' => array(
				'token'   => 'receipt_uid',
				'token2'  => 'reject_code',
				'token3'  => '',
				'token10' => 'first_name',
				'token20' => '',
			),
			'kavenegar_custom_text'   => '',
			'kavenegar_test_receptor' => '',
			'sms_enabled'             => 1,
			// Telegram.
			'telegram_bot_token'      => '',
			'telegram_chat_ids'       => '',
			'telegram_enabled'        => 1,
			// Orders & customers.
			'order_status'            => 'completed',
			'currency_mode'           => 'auto',
			'currency_multiplier'     => '1',
			'fallback_email_domain'   => '', // Empty = this site's own domain.
			// Email.
			'course_access_text'      => '<p>برای مشاهده دوره، با نام کاربری و رمز عبور زیر وارد حساب کاربری سایت شوید و به بخش <strong>«دوره‌های من»</strong> مراجعه کنید.</p>',
			'email_custom_css'        => '',
			'email_logo_id'           => 0, // Brand logo: emails + customer page.
			'form_logo_show'          => 1,
			'access_tutorial_url'     => '',
			'email_enabled'           => 1,
			// Reviewer direct link.
			'portal_slug'             => 'review-panel',
			'portal_username'         => '',
			'portal_password_hash'    => '',
			'portal_session_hours'    => 12,
			'portal_session_gen'      => 1,
			// Logs.
			'log_retention_days'      => 90,
			// Appearance.
			'font_body'               => 'inherit',
			'font_heading'            => 'inherit',
			'font_custom'             => '',
			'uploaded_fonts'          => array(), // [family, file, format, weight, style].
			'primary_color'           => '#630000',
			'card_theme'              => 'burgundy',
			// Pages / links.
			'standalone_slug'         => 'card-payment',
			'standalone_theme_styles' => 0,
			'form_page_id'            => 0,
			'portal_page_id'          => 0,
			// Rate limit.
			'rate_limit_per_hour'     => 6,
			// Uninstall.
			'delete_data_on_uninstall' => 0,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	public static function update( array $values ) {
		$merged = array_merge( self::all(), $values );
		update_option( self::OPTION, $merged, true ); // Autoloaded: read on every request (rewrite slugs).
		self::$cache = null;
	}

	public static function flush_cache() {
		self::$cache = null;
	}

	/** Token value sources an administrator can map Kavenegar tokens to. */
	public static function token_sources() {
		return array(
			''              => 'بدون مقدار',
			'receipt_uid'   => 'شناسه رسید',
			'first_name'    => 'نام مشتری',
			'last_name'     => 'نام خانوادگی مشتری',
			'full_name'     => 'نام و نام خانوادگی',
			'amount'        => 'مبلغ واریزی (تومان، فقط رقم)',
			'order_id'      => 'شماره سفارش ووکامرس',
			'product_names' => 'نام دوره‌ها (نام نمایشی)',
			'course_name'   => 'نام اولین دوره فعال‌شده',
			'phone'         => 'شماره موبایل',
			'email'         => 'ایمیل (فقط حروف و ارقام آن ارسال می‌شود)',
			'password'      => 'رمز عبور انتخابی مشتری',
			'username'      => 'نام کاربری حساب',
			'site_name'     => 'نام سایت',
			'reject_code'   => 'کد لینک اختصاصی رد (برای استفاده در لینک داخل متن الگو)',
			'submit_date'   => 'تاریخ ثبت (شمسی)',
			'custom_text'   => 'متن ثابت دلخواه',
		);
	}

	/** Bank-card designs for the customer page. */
	public static function card_themes() {
		return array(
			'burgundy' => 'زرشکی کلاسیک',
			'black'    => 'مشکی مات با طلایی',
			'navy'     => 'اقیانوسی',
			'emerald'  => 'زمردی',
			'pearl'    => 'صدفی روشن',
			'aurora'   => 'شفق (بنفش و صورتی)',
			'rosegold' => 'رزگلد براشد',
			'silver'   => 'نقره‌ای تیتانیومی',
			'glass'    => 'شیشه‌ای مات',
			'sunset'   => 'غروب',
			'midnight' => 'شب پرستاره',
			'turquoise' => 'کاشی فیروزه‌ای',
			'obsidian' => 'ابسیدین با لبه نئون',
			'onyx'     => 'اونیکس با طلاکوب',
			'liquid'   => 'شیشه مایع',
			'holo'     => 'هولوگرافیک',
		);
	}

	/** Font options: inherit, system and every uploaded font family. */
	public static function font_choices() {
		$choices = array(
			'inherit'   => 'ارث‌بری از قالب سایت',
			'system'    => 'فونت سیستمی (Tahoma / Segoe UI)',
			'YekanBakh' => 'YekanBakh (در صورت بارگذاری توسط قالب)',
			'IRANSansX' => 'IRANSansX (در صورت بارگذاری توسط قالب)',
			'Vazirmatn' => 'Vazirmatn (در صورت بارگذاری توسط قالب)',
		);
		foreach ( NP_Fonts::families() as $family ) {
			$choices[ 'upload:' . $family ] = $family . ' (فونت بارگذاری‌شده)';
		}
		$choices['custom'] = 'نام فونت دلخواه';
		return $choices;
	}

	private static function font_value( $key ) {
		$font = (string) self::get( $key, 'inherit' );
		if ( 'custom' === $font ) {
			$custom = preg_replace( '/[^A-Za-z0-9 \-_]/', '', (string) self::get( 'font_custom', '' ) );
			return $custom ? "'" . $custom . "', var(--np-font-fallback)" : 'inherit';
		}
		if ( 'system' === $font ) {
			return 'Tahoma, "Segoe UI", system-ui, sans-serif';
		}
		if ( 0 === strpos( $font, 'upload:' ) ) {
			$family = substr( $font, 7 );
			return in_array( $family, NP_Fonts::families(), true ) ? "'" . $family . "', var(--np-font-fallback)" : 'inherit';
		}
		if ( 'inherit' === $font || ! array_key_exists( $font, self::font_choices() ) ) {
			// Theme font, detected from the live site (see NP_Theme_Fonts).
			$theme = NP_Theme_Fonts::stack( 'font_heading' === $key ? 'heading' : 'body' );
			return '' !== $theme ? $theme : 'inherit';
		}
		return "'" . $font . "', var(--np-font-fallback)";
	}

	/** CSS font-family for body text of plugin UIs ('inherit' when the theme font is unknown). */
	public static function font_css() {
		return self::font_value( 'font_body' );
	}

	/** CSS font-family for headings of plugin UIs. */
	public static function heading_font_css() {
		$v = self::font_value( 'font_heading' );
		return 'inherit' === $v ? self::font_css() : $v;
	}

	/** Display data for a product as configured by the admin. */
	public static function product_override( $product_id ) {
		$all = (array) self::get( 'product_overrides', array() );
		$o   = isset( $all[ $product_id ] ) && is_array( $all[ $product_id ] ) ? $all[ $product_id ] : array();
		return array(
			'name'     => isset( $o['name'] ) ? (string) $o['name'] : '',
			'image_id' => isset( $o['image_id'] ) ? absint( $o['image_id'] ) : 0,
			'price'      => isset( $o['price'] ) && '' !== $o['price'] ? (int) $o['price'] : null,
			'hide_price' => (bool) self::get( 'hide_prices', 0 ), // Global since 1.2.0.
		);
	}

	/** True when any SMS token sends the customer's password (passwords must then be letters/digits only). */
	public static function sms_sends_password() {
		foreach ( array( 'kavenegar_tokens_approve', 'kavenegar_tokens_reject' ) as $k ) {
			if ( in_array( 'password', (array) self::get( $k, array() ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sanitize a posted settings section. Only keys belonging to $section are touched.
	 *
	 * @return array{0:array,1:array} sanitized values and error messages.
	 */
	public static function sanitize_section( $section, array $in ) {
		$out    = array();
		$errors = array();
		$text   = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) ? sanitize_text_field( wp_unslash( $in[ $k ] ) ) : '';
		};
		$int    = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) ? (int) NP_Validator::normalize_digits( preg_replace( '/[,\x{066C}\s]/u', '', wp_unslash( $in[ $k ] ) ) ) : 0;
		};

		switch ( $section ) {
			case 'bank':
				$out['bank_name']           = $text( 'bank_name' );
				$card                       = preg_replace( '/\D/', '', NP_Validator::normalize_digits( $text( 'card_number' ) ) );
				$out['card_number']         = $card;
				if ( '' !== $card && ! preg_match( '/^\d{16}$/', $card ) ) {
					$errors[] = 'شماره کارت باید ۱۶ رقم باشد.';
				}
				$iban = strtoupper( preg_replace( '/[\s\-]/', '', NP_Validator::normalize_digits( $text( 'iban' ) ) ) );
				if ( '' !== $iban && 0 !== strpos( $iban, 'IR' ) ) {
					$iban = 'IR' . $iban;
				}
				$out['iban'] = $iban;
				if ( '' !== $iban && ! NP_Validator::is_valid_iban( $iban ) ) {
					$errors[] = 'شماره شبا معتبر نیست (باید با IR و ۲۴ رقم باشد و رقم کنترلی درست باشد).';
				}
				$out['account_holder']      = $text( 'account_holder' );
				$out['bank_logo_id']        = absint( $in['bank_logo_id'] ?? 0 );
				$out['account_description'] = isset( $in['account_description'] ) ? sanitize_textarea_field( wp_unslash( $in['account_description'] ) ) : '';
				$out['iban_threshold']      = max( 0, $int( 'iban_threshold' ) );
				$out['show_card_and_iban']  = empty( $in['show_card_and_iban'] ) ? 0 : 1;
				break;

			case 'general':
				$out['form_title']          = $text( 'form_title' );
				$out['form_intro']          = isset( $in['form_intro'] ) ? sanitize_textarea_field( wp_unslash( $in['form_intro'] ) ) : '';
				$out['max_upload_mb']       = min( 20, max( 1, $int( 'max_upload_mb' ) ) );
				$out['min_amount']          = max( 1, $int( 'min_amount' ) );
				$out['max_amount']          = max( $out['min_amount'], $int( 'max_amount' ) );
				$out['rate_limit_per_hour'] = min( 100, max( 1, $int( 'rate_limit_per_hour' ) ) );
				$out['retention_days']      = min( 3650, max( 1, $int( 'retention_days' ) ) );
				$out['retention_undecided'] = empty( $in['retention_undecided'] ) ? 0 : 1;
				$out['form_page_id']        = absint( $in['form_page_id'] ?? 0 );
				$slug                       = sanitize_title( wp_unslash( $in['standalone_slug'] ?? '' ) );
				$out['standalone_slug']     = '' !== $slug ? $slug : 'card-payment';
				if ( $out['standalone_slug'] !== self::get( 'standalone_slug' ) ) {
					update_option( 'np_flush_rewrite', 1, false );
				}

				$out['portal_page_id']      = absint( $in['portal_page_id'] ?? 0 );
				$out['delete_data_on_uninstall'] = empty( $in['delete_data_on_uninstall'] ) ? 0 : 1;
				$out['log_retention_days']       = min( 3650, max( 7, $int( 'log_retention_days' ) ) );
				$out['reject_link_days']         = min( 3650, max( 1, $int( 'reject_link_days' ) ) );
				$support                         = trim( (string) wp_unslash( $in['support_url'] ?? '' ) );
				$out['support_url']              = '' === $support ? '' : esc_url_raw( $support, array( 'https', 'http', 'tel', 'mailto' ) );
				if ( '' !== $support && '' === $out['support_url'] ) {
					$errors[] = 'لینک پشتیبانی معتبر نیست. نشانی کامل (https://...) یا شماره تلفن به شکل tel:021... وارد کنید.';
				}
				$out['hard_delete_enabled']      = empty( $in['hard_delete_enabled'] ) ? 0 : 1;
				break;

			case 'sms':
				$out['sms_enabled'] = empty( $in['sms_enabled'] ) ? 0 : 1;
				$key                = $text( 'kavenegar_api_key' );
				if ( '' !== $key ) {
					if ( ! preg_match( '/^[A-Za-z0-9+\/=\-]{20,200}$/', $key ) ) {
						$errors[] = 'کلید API کاوه‌نگار ساختار معتبری ندارد.';
					} else {
						$out['kavenegar_api_key'] = $key;
					}
				}
				if ( ! empty( $in['kavenegar_api_key_clear'] ) ) {
					$out['kavenegar_api_key'] = '';
				}
				foreach ( array( 'kavenegar_approve_tpl', 'kavenegar_reject_tpl' ) as $tk ) {
					$tpl = $text( $tk );
					if ( '' !== $tpl && ! preg_match( '/^[A-Za-z0-9\-]{1,100}$/', $tpl ) ) {
						$errors[] = 'نام قالب کاوه‌نگار فقط می‌تواند شامل حروف و ارقام انگلیسی باشد (بدون فاصله و زیرخط).';
						$tpl      = '';
					}
					$out[ $tk ] = $tpl;
				}
				$sources = self::token_sources();
				foreach ( array( 'kavenegar_tokens_approve', 'kavenegar_tokens_reject' ) as $map_key ) {
					$map = array();
					foreach ( self::TOKEN_NAMES as $tn ) {
						$v          = isset( $in[ $map_key ][ $tn ] ) ? sanitize_key( wp_unslash( $in[ $map_key ][ $tn ] ) ) : '';
						$map[ $tn ] = array_key_exists( $v, $sources ) ? $v : '';
					}
					if ( '' === $map['token'] ) {
						$errors[]     = 'متغیر token در کاوه‌نگار الزامی است؛ مقدار «شناسه رسید» برای آن تنظیم شد.';
						$map['token'] = 'receipt_uid';
					}
					$out[ $map_key ] = $map;
				}
				$out['kavenegar_custom_text'] = $text( 'kavenegar_custom_text' );
				$test                         = NP_Validator::normalize_phone( $text( 'kavenegar_test_receptor' ) );
				$out['kavenegar_test_receptor'] = NP_Validator::is_valid_mobile( $test ) ? $test : '';
				break;

			case 'telegram':
				$out['telegram_enabled'] = empty( $in['telegram_enabled'] ) ? 0 : 1;
				$tok                     = $text( 'telegram_bot_token' );
				if ( '' !== $tok ) {
					if ( ! preg_match( '/^\d{5,15}:[A-Za-z0-9_\-]{30,60}$/', $tok ) ) {
						$errors[] = 'توکن ربات تلگرام ساختار معتبری ندارد.';
					} else {
						$out['telegram_bot_token'] = $tok;
					}
				}
				if ( ! empty( $in['telegram_bot_token_clear'] ) ) {
					$out['telegram_bot_token'] = '';
				}
				$ids = preg_split( '/[\s,،]+/u', NP_Validator::normalize_digits( $text( 'telegram_chat_ids' ) ), -1, PREG_SPLIT_NO_EMPTY );
				$ok  = array();
				foreach ( $ids as $id ) {
					if ( preg_match( '/^-?\d{3,20}$/', $id ) ) {
						$ok[] = $id;
					} else {
						$errors[] = sprintf( 'شناسه تلگرام «%s» نامعتبر است و حذف شد.', $id );
					}
				}
				$out['telegram_chat_ids'] = implode( ',', array_unique( $ok ) );
				break;

			case 'orders':
				$status              = sanitize_key( $in['order_status'] ?? 'completed' );
				$out['order_status'] = in_array( $status, self::ALLOWED_STATUS, true ) ? $status : 'completed';
				$mode                = sanitize_key( $in['currency_mode'] ?? 'auto' );
				$out['currency_mode'] = in_array( $mode, array( 'auto', 'manual' ), true ) ? $mode : 'auto';
				$mult                = trim( NP_Validator::normalize_digits( $text( 'currency_multiplier' ) ) );
				if ( ! preg_match( '/^\d+(\.\d{1,4})?$/', $mult ) || (float) $mult <= 0 ) {
					$errors[] = 'ضریب تبدیل تومان باید عددی مثبت باشد (مثلاً 1 برای تومان یا 10 برای ریال).';
					$mult     = '1';
				}
				$out['currency_multiplier'] = $mult;
				$domain                     = strtolower( $text( 'fallback_email_domain' ) );
				$out['fallback_email_domain'] = preg_match( '/^[a-z0-9.\-]+\.[a-z]{2,}$/', $domain ) ? $domain : '';
				break;

			case 'email':
				$out['email_enabled'] = empty( $in['email_enabled'] ) ? 0 : 1;
				$html                 = isset( $in['course_access_text'] ) ? (string) wp_unslash( $in['course_access_text'] ) : '';
				// Administrators with unfiltered_html may use any markup; others get post-safe HTML.
				$out['course_access_text'] = current_user_can( 'unfiltered_html' ) ? $html : wp_kses_post( $html );
				$css                       = isset( $in['email_custom_css'] ) ? (string) wp_unslash( $in['email_custom_css'] ) : '';
				$out['email_custom_css']   = trim( str_ireplace( array( '</style', '<script', '<' ), '', wp_strip_all_tags( $css ) ) );
				$url                       = esc_url_raw( trim( (string) wp_unslash( $in['access_tutorial_url'] ?? '' ) ), array( 'http', 'https' ) );
				$out['access_tutorial_url'] = $url;
				if ( '' !== trim( (string) ( $in['access_tutorial_url'] ?? '' ) ) && '' === $url ) {
					$errors[] = 'لینک آموزش دسترسی به دوره معتبر نیست.';
				}
				break;

			case 'portal':
				$slug                       = sanitize_title( wp_unslash( $in['portal_slug'] ?? '' ) );
				$out['portal_slug']         = '' !== $slug ? $slug : 'review-panel';
				if ( $out['portal_slug'] === self::get( 'standalone_slug' ) ) {
					$errors[]           = 'نامک پنل بررسی نباید با نامک صفحه ثبت رسید یکی باشد.';
					$out['portal_slug'] = 'review-panel';
				}
				if ( $out['portal_slug'] !== self::get( 'portal_slug' ) ) {
					update_option( 'np_flush_rewrite', 1, false );
				}
				$user = sanitize_user( wp_unslash( $in['portal_username'] ?? '' ), true );
				$out['portal_username']      = $user;
				$out['portal_session_hours'] = min( 72, max( 1, $int( 'portal_session_hours' ) ) );
				$pass                        = isset( $in['portal_password'] ) ? (string) wp_unslash( $in['portal_password'] ) : '';
				$credentials_changed         = $user !== self::get( 'portal_username' );
				if ( '' !== $pass ) {
					if ( strlen( $pass ) < 10 ) {
						$errors[] = 'رمز عبور پنل بررسی باید حداقل ۱۰ کاراکتر باشد؛ تغییری اعمال نشد.';
					} else {
						$out['portal_password_hash'] = wp_hash_password( $pass );
						$credentials_changed         = true;
					}
				}
				if ( '' !== $user && strlen( $user ) < 4 ) {
					$errors[] = 'نام کاربری پنل بررسی باید حداقل ۴ کاراکتر باشد.';
				}
				if ( $credentials_changed ) {
					// Log out every existing direct-link session.
					$out['portal_session_gen'] = (int) self::get( 'portal_session_gen', 1 ) + 1;
				}
				break;

			case 'appearance':
				foreach ( array( 'font_body', 'font_heading' ) as $fk ) {
					$font       = sanitize_text_field( wp_unslash( $in[ $fk ] ?? 'inherit' ) );
					$out[ $fk ] = array_key_exists( $font, self::font_choices() ) ? $font : 'inherit';
				}
				$out['standalone_theme_styles'] = empty( $in['standalone_theme_styles'] ) ? 0 : 1;
				$out['email_logo_id']           = absint( $in['email_logo_id'] ?? 0 );
				$theme                          = sanitize_key( $in['card_theme'] ?? 'burgundy' );
				$out['card_theme']              = array_key_exists( $theme, self::card_themes() ) ? $theme : 'burgundy';
				$out['form_logo_show']          = empty( $in['form_logo_show'] ) ? 0 : 1;
				$out['font_custom']  = preg_replace( '/[^A-Za-z0-9 \-_]/', '', $text( 'font_custom' ) );
				$color               = sanitize_hex_color( $in['primary_color'] ?? '' );
				$out['primary_color'] = $color ? $color : '#630000';
				break;
		}

		return array( $out, $errors );
	}

	public static function telegram_chat_ids() {
		$raw = (string) self::get( 'telegram_chat_ids', '' );
		return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
	}

	public static function visible_products() {
		return array_values( array_unique( array_map( 'absint', (array) self::get( 'visible_products', array() ) ) ) );
	}

	/** Reviewer portal URL: the direct link (works for both gate logins and WP reviewers). */
	public static function portal_url( $receipt_uid = '' ) {
		$url = NP_Portal_Gate::url();
		if ( $receipt_uid ) {
			$url = add_query_arg( 'receipt', rawurlencode( $receipt_uid ), $url );
		}
		return $url;
	}
}

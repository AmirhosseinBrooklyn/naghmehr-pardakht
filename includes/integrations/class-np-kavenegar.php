<?php
/**
 * Kavenegar Verify Lookup client (https://kavenegar.com/rest.html).
 *
 * Endpoint: https://api.kavenegar.com/v1/{API-KEY}/verify/lookup.json
 * Sent as POST form fields (same as the official kavenegar-php SDK's verifyLookup()).
 * Parameters: receptor, template, token (required), token2, token3, token10, token20.
 * Token rules per docs: token/token2/token3 | letters/digits, no spaces, ≤100 chars;
 * token10 | up to 5 spaces; token20 | up to 8 spaces.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Kavenegar {

	const ENDPOINT = 'https://api.kavenegar.com/v1/%s/verify/lookup.json';

	/** Documented return.status codes => Persian explanation. */
	public static function status_messages() {
		return array(
			400 => 'پارامترهای ارسالی ناقص است.',
			401 => 'حساب کاربری کاوه‌نگار غیرفعال شده است.',
			402 => 'عملیات ناموفق بود.',
			403 => 'کلید API کاوه‌نگار نامعتبر است.',
			404 => 'متد درخواستی شناخته نشد.',
			405 => 'نوع درخواست (GET/POST) نادرست است.',
			406 => 'پارامترهای اجباری خالی ارسال شده‌اند.',
			407 => 'دسترسی به این سرویس مجاز نیست (تنظیمات IP حساب را بررسی کنید).',
			409 => 'سرور کاوه‌نگار در حال حاضر قادر به پاسخگویی نیست؛ بعداً تلاش کنید.',
			411 => 'شماره گیرنده نامعتبر است.',
			412 => 'خط ارسال‌کننده نامعتبر است.',
			413 => 'متن پیام خالی یا بیش از حد طولانی است.',
			414 => 'حجم درخواست بیش از حد مجاز است.',
			416 => 'IP سرور با تنظیمات حساب کاوه‌نگار مطابقت ندارد.',
			418 => 'اعتبار حساب کاوه‌نگار کافی نیست.',
			422 => 'داده‌ها به دلیل کاراکترهای نامناسب قابل پردازش نیستند.',
			424 => 'الگوی پیامک پیدا نشد یا هنوز توسط کاوه‌نگار تأیید نشده است.',
			426 => 'استفاده از این متد نیازمند سرویس پیشرفته است.',
			428 => 'ارسال تماس صوتی ممکن نیست (توکن باید فقط عدد باشد).',
			429 => 'IP محدود شده است.',
			431 => 'ساختار کد (توکن) صحیح نیست؛ شامل فاصله یا کاراکتر غیرمجاز است.',
			432 => 'پارامتر کد در متن الگو یافت نشد.',
			451 => 'تعداد درخواست‌ها در بازه زمانی بیش از حد مجاز است.',
			501 => 'فقط امکان ارسال پیامک تست به شماره صاحب حساب وجود دارد.',
			607 => 'نام تگ نامعتبر است.',
		);
	}

	/**
	 * Sanitize a token value according to Kavenegar's documented restrictions.
	 */
	public static function sanitize_token( $name, $value ) {
		$value = NP_Validator::normalize_digits( (string) $value );
		$value = str_replace( "\u{200C}", ' ', $value );
		// Keep Persian/Arabic letters, Latin letters, digits and spaces only.
		$value = preg_replace( '/[^\p{Arabic}A-Za-z0-9 ]+/u', ' ', $value );
		$value = preg_replace( '/[\x{0660}-\x{066D}\x{06D4}\x{060C}\x{061B}\x{061F}]/u', ' ', $value );
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) );

		$max_spaces = array(
			'token'   => 0,
			'token2'  => 0,
			'token3'  => 0,
			'token10' => 5,
			'token20' => 8,
		);
		$allowed = $max_spaces[ $name ] ?? 0;
		$parts   = '' === $value ? array() : explode( ' ', $value );
		if ( count( $parts ) > $allowed + 1 ) {
			$head  = array_slice( $parts, 0, $allowed );
			$tail  = implode( '', array_slice( $parts, $allowed ) );
			$parts = array_merge( $head, array( $tail ) );
		}
		$value = 0 === $allowed ? implode( '', $parts ) : implode( ' ', $parts );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 100, 'UTF-8' ) : substr( $value, 0, 100 );
	}

	/**
	 * Send a Verify Lookup message.
	 *
	 * @param string $receptor 09xxxxxxxxx
	 * @param string $template Approved template name.
	 * @param array  $tokens   token, token2, token3, token10, token20.
	 * @return array{success:bool,code?:string,message?:string,message_id?:string,provider_status?:string}
	 */
	public static function lookup( $receptor, $template, array $tokens ) {
		$key = (string) NP_Settings::get( 'kavenegar_api_key', '' );
		if ( '' === $key ) {
			return array(
				'success' => false,
				'code'    => 'not_configured',
				'message' => 'کلید API کاوه‌نگار تنظیم نشده است.',
			);
		}
		if ( ! NP_Validator::is_valid_mobile( $receptor ) ) {
			return array(
				'success' => false,
				'code'    => 'invalid_receptor',
				'message' => 'شماره موبایل گیرنده معتبر نیست.',
			);
		}
		if ( '' === (string) $template ) {
			return array(
				'success' => false,
				'code'    => 'no_template',
				'message' => 'نام الگوی پیامک تنظیم نشده است.',
			);
		}

		$body = array(
			'receptor' => $receptor,
			'template' => $template,
		);
		foreach ( NP_Settings::TOKEN_NAMES as $tn ) {
			if ( isset( $tokens[ $tn ] ) ) {
				$v = self::sanitize_token( $tn, $tokens[ $tn ] );
				if ( '' !== $v ) {
					$body[ $tn ] = $v;
				}
			}
		}
		if ( empty( $body['token'] ) ) {
			return array(
				'success' => false,
				'code'    => 'empty_token',
				'message' => 'مقدار متغیر اجباری token خالی است.',
			);
		}

		$response = wp_remote_post(
			sprintf( self::ENDPOINT, rawurlencode( $key ) ),
			array(
				'timeout' => 15,
				'body'    => $body,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'code'    => 'network',
				'message' => 'خطای شبکه در ارتباط با کاوه‌نگار: ' . self::redact( $response->get_error_message(), $key ),
			);
		}

		$http = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) || ! isset( $json['return']['status'] ) ) {
			return array(
				'success' => false,
				'code'    => 'http_' . $http,
				'message' => sprintf( 'پاسخ نامعتبر از کاوه‌نگار دریافت شد (کد HTTP %d).', $http ),
			);
		}

		$status = (int) $json['return']['status'];
		if ( 200 !== $status ) {
			$messages = self::status_messages();
			$text     = $messages[ $status ] ?? ( 'خطای کاوه‌نگار: ' . sanitize_text_field( (string) ( $json['return']['message'] ?? '' ) ) );
			return array(
				'success' => false,
				'code'    => (string) $status,
				'message' => self::redact( $text, $key ),
			);
		}

		$entry = isset( $json['entries'][0] ) && is_array( $json['entries'][0] ) ? $json['entries'][0] : array();
		if ( empty( $entry['messageid'] ) ) {
			return array(
				'success' => false,
				'code'    => 'no_entry',
				'message' => 'کاوه‌نگار وضعیت موفق برگرداند اما شناسه پیام دریافت نشد.',
			);
		}
		$entry_status = isset( $entry['status'] ) ? (int) $entry['status'] : 0;
		// Message-level failure codes from the docs: 6 failed, 11 undelivered, 13 cancelled, 14 blocked, 100 invalid.
		if ( in_array( $entry_status, array( 6, 11, 13, 14, 100 ), true ) ) {
			return array(
				'success'         => false,
				'code'            => 'entry_' . $entry_status,
				'message'         => 'پیامک توسط اپراتور ارسال نشد: ' . sanitize_text_field( (string) ( $entry['statustext'] ?? '' ) ),
				'message_id'      => (string) $entry['messageid'],
				'provider_status' => (string) $entry_status,
			);
		}
		return array(
			'success'         => true,
			'message_id'      => (string) $entry['messageid'],
			'provider_status' => $entry_status . ( isset( $entry['statustext'] ) ? ' ' . sanitize_text_field( $entry['statustext'] ) : '' ),
		);
	}

	private static function redact( $text, $key ) {
		return $key ? str_replace( $key, '[API-KEY]', (string) $text ) : (string) $text;
	}
}

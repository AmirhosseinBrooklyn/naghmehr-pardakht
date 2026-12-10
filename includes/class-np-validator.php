<?php
/**
 * Input normalization and validation shared by the customer form and reviewer edits.
 *
 * Pure PHP (no WordPress calls except is_email when available) so it can be unit tested.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Validator {

	/** Convert Persian (۰-۹) and Arabic-Indic (٠-٩) digits to ASCII. */
	public static function normalize_digits( $value ) {
		$value = (string) $value;
		$fa    = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$ar    = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$en    = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		return str_replace( $ar, $en, str_replace( $fa, $en, $value ) );
	}

	public static function to_persian_digits( $value ) {
		return str_replace( array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), (string) $value );
	}

	/** Unify Arabic variants of Persian letters and collapse whitespace. */
	public static function normalize_name( $value ) {
		$value = (string) $value;
		$value = str_replace( array( 'ي', 'ى', 'ك', 'ة', "\u{200F}", "\u{200E}" ), array( 'ی', 'ی', 'ک', 'ه', '', '' ), $value );
		$value = preg_replace( '/[\x{064B}-\x{065F}\x{0670}]/u', '', $value ); // Diacritics.
		$value = preg_replace( '/\s+/u', ' ', $value );
		$value = preg_replace( '/\x{200C}{2,}/u', "\u{200C}", $value );
		// Unicode-aware trim (byte-level trim() would cut multibyte letters sharing bytes with ZWNJ).
		return (string) preg_replace( '/^[\s\x{200C}]+|[\s\x{200C}]+$/u', '', $value );
	}

	/** Persian-script letters, spaces and ZWNJ only. Digits and punctuation are rejected. */
	public static function is_valid_persian_name( $value ) {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		if ( $len < 2 || $len > 60 ) {
			return false;
		}
		return (bool) preg_match( '/^[\x{0621}-\x{063A}\x{0641}-\x{064A}\x{067E}\x{0686}\x{0698}\x{06A9}\x{06AF}\x{06CC}\x{06C0}\x{0622}\x{0623}\x{0624}\x{0626}\x{200C} ]+$/u', $value );
	}

	/** Normalize a mobile number: digits only, +98/0098/98 prefixes converted to leading 0. */
	public static function normalize_phone( $value ) {
		$value = self::normalize_digits( $value );
		$value = preg_replace( '/[\s\-\(\)\.]/', '', $value );
		if ( preg_match( '/^(\+98|0098)(9\d{9})$/', $value, $m ) ) {
			$value = '0' . $m[2];
		} elseif ( preg_match( '/^98(9\d{9})$/', $value, $m ) ) {
			$value = '0' . $m[1];
		}
		return $value;
	}

	/** Exactly 11 digits starting with 09. */
	public static function is_valid_mobile( $value ) {
		return (bool) preg_match( '/^09\d{9}$/', (string) $value );
	}

	/** 09xxxxxxxxx => 989xxxxxxxxx (format required by the hodhod_phone meta). */
	public static function to_hodhod_format( $mobile ) {
		return self::is_valid_mobile( $mobile ) ? '98' . substr( $mobile, 1 ) : '';
	}

	public static function normalize_email( $value ) {
		return strtolower( trim( self::normalize_digits( (string) $value ) ) );
	}

	public static function is_valid_email( $value ) {
		if ( '' === $value || strlen( $value ) > 190 ) {
			return false;
		}
		if ( function_exists( 'is_email' ) ) {
			return (bool) is_email( $value );
		}
		return false !== filter_var( $value, FILTER_VALIDATE_EMAIL );
	}

	/** Parse a Toman amount typed with Persian/English digits and separators. Returns int or null. */
	public static function parse_amount( $value ) {
		$value = self::normalize_digits( (string) $value );
		$value = preg_replace( '/[\s,\x{066C}\x{060C}\.\x{066B}]/u', '', $value );
		if ( ! preg_match( '/^\d{1,13}$/', $value ) ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * Password policy: 12+ characters, at least one letter and one digit.
	 *
	 * @return string '' when valid, otherwise a Persian error message.
	 */
	public static function password_error( $password, $letters_digits_only = false ) {
		$password = (string) $password;
		$len      = function_exists( 'mb_strlen' ) ? mb_strlen( $password, 'UTF-8' ) : strlen( $password );
		if ( $len < 12 ) {
			return 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.';
		}
		if ( $len > 128 ) {
			return 'رمز عبور بیش از حد طولانی است.';
		}
		if ( ! preg_match( '/\p{L}/u', $password ) ) {
			return 'رمز عبور باید حداقل یک حرف داشته باشد.';
		}
		if ( ! preg_match( '/[0-9۰-۹٠-٩]/u', $password ) ) {
			return 'رمز عبور باید حداقل یک عدد داشته باشد.';
		}
		// When the password is sent by SMS, Kavenegar tokens accept only letters and digits.
		if ( $letters_digits_only && preg_match( '/[^\p{L}\p{N}]/u', $password ) ) {
			return 'رمز عبور فقط می‌تواند شامل حروف و اعداد باشد (بدون فاصله و نماد).';
		}
		return '';
	}

	/** Iranian IBAN (Sheba): IR + 24 digits, ISO 13616 mod-97 checksum. */
	public static function is_valid_iban( $iban ) {
		if ( ! preg_match( '/^IR\d{24}$/', $iban ) ) {
			return false;
		}
		$rearranged = substr( $iban, 4 ) . '1827' . substr( $iban, 2, 2 ); // I=18, R=27.
		$mod        = 0;
		foreach ( str_split( $rearranged ) as $digit ) {
			$mod = ( $mod * 10 + (int) $digit ) % 97;
		}
		return 1 === $mod;
	}

	/**
	 * Validate customer fields (used by public submission and reviewer edits).
	 *
	 * @param array $data first_name,last_name,phone,email,is_overseas.
	 * @return array{0:array,1:array} normalized data and field => message errors.
	 */
	public static function validate_customer( array $data ) {
		$errors = array();
		$out    = array(
			'first_name'  => self::normalize_name( $data['first_name'] ?? '' ),
			'last_name'   => self::normalize_name( $data['last_name'] ?? '' ),
			'is_overseas' => ! empty( $data['is_overseas'] ) ? 1 : 0,
			'phone'       => self::normalize_phone( $data['phone'] ?? '' ),
			'email'       => self::normalize_email( $data['email'] ?? '' ),
		);

		if ( '' === $out['first_name'] ) {
			$errors['first_name'] = 'لطفاً نام را وارد کنید.';
		} elseif ( ! self::is_valid_persian_name( $out['first_name'] ) ) {
			$errors['first_name'] = 'نام باید فقط با حروف فارسی نوشته شود.';
		}
		if ( '' === $out['last_name'] ) {
			$errors['last_name'] = 'لطفاً نام خانوادگی را وارد کنید.';
		} elseif ( ! self::is_valid_persian_name( $out['last_name'] ) ) {
			$errors['last_name'] = 'نام خانوادگی باید فقط با حروف فارسی نوشته شود.';
		}

		if ( $out['is_overseas'] ) {
			$out['phone'] = '';
			if ( '' === $out['email'] ) {
				$errors['email'] = 'برای هنرجویان خارج از کشور وارد کردن ایمیل الزامی است.';
			}
		} elseif ( '' === $out['phone'] ) {
			$errors['phone'] = 'لطفاً شماره موبایل را وارد کنید.';
		} elseif ( ! self::is_valid_mobile( $out['phone'] ) ) {
			$errors['phone'] = 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.';
		}

		if ( '' !== $out['email'] && ! self::is_valid_email( $out['email'] ) ) {
			$errors['email'] = 'آدرس ایمیل معتبر نیست.';
		}

		return array( $out, $errors );
	}
}

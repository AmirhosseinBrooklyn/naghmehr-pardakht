<?php
/**
 * Display helpers: Jalali (Solar Hijri) dates and Toman formatting with Persian digits.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Format {

	/** Gregorian => Jalali conversion (standard arithmetic algorithm). */
	public static function gregorian_to_jalali( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy   += intdiv( $days - 1, 365 );
			$days  = ( $days - 1 ) % 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	/** Jalali => Gregorian (used to parse date filters typed in Jalali). */
	public static function jalali_to_gregorian( $jy, $jm, $jd ) {
		$jy  += 1595;
		$days = -355668 + ( 365 * $jy ) + ( intdiv( $jy, 33 ) * 8 ) + intdiv( ( $jy % 33 ) + 3, 4 ) + $jd + ( ( $jm < 7 ) ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
		$gy   = 400 * intdiv( $days, 146097 );
		$days %= 146097;
		if ( $days > 36524 ) {
			$gy  += 100 * intdiv( --$days, 36524 );
			$days %= 36524;
			if ( $days >= 365 ) {
				$days++;
			}
		}
		$gy  += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$gy  += intdiv( $days - 1, 365 );
			$days = ( $days - 1 ) % 365;
		}
		$gd   = $days + 1;
		$leap = ( ( 0 === $gy % 4 && 0 !== $gy % 100 ) || 0 === $gy % 400 );
		$sal  = array( 0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		for ( $gm = 0; $gm < 13 && $gd > $sal[ $gm ]; $gm++ ) {
			$gd -= $sal[ $gm ];
		}
		return array( $gy, $gm, $gd );
	}

	/**
	 * Format a UTC MySQL datetime as a Jalali date in the site timezone.
	 *
	 * @param string $mysql_utc  'Y-m-d H:i:s' in UTC.
	 * @param bool   $with_time  Append H:i.
	 */
	public static function jdate( $mysql_utc, $with_time = true ) {
		if ( empty( $mysql_utc ) ) {
			return '-';
		}
		try {
			$dt = new DateTime( $mysql_utc, new DateTimeZone( 'UTC' ) );
			$dt->setTimezone( wp_timezone() );
		} catch ( Exception $e ) {
			return '-';
		}
		list( $jy, $jm, $jd ) = self::gregorian_to_jalali( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
		$out = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
		if ( $with_time ) {
			$out .= ' | ' . $dt->format( 'H:i' );
		}
		return NP_Validator::to_persian_digits( $out );
	}

	/** Parse "1403/09/15" (Persian or English digits) to a Y-m-d gregorian string, or ''. */
	public static function parse_jalali_date( $value ) {
		$value = NP_Validator::normalize_digits( trim( (string) $value ) );
		if ( ! preg_match( '#^(\d{4})[/\-](\d{1,2})[/\-](\d{1,2})$#', $value, $m ) ) {
			return '';
		}
		$jy = (int) $m[1];
		$jm = (int) $m[2];
		$jd = (int) $m[3];
		if ( $jy < 1300 || $jy > 1600 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31 ) {
			return '';
		}
		list( $gy, $gm, $gd ) = self::jalali_to_gregorian( $jy, $jm, $jd );
		return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
	}

	/** 12500000 => "۱۲٬۵۰۰٬۰۰۰ تومان". */
	public static function toman( $amount, $with_unit = true ) {
		$s = number_format( (float) $amount, 0, '.', '٬' );
		$s = NP_Validator::to_persian_digits( $s );
		return $with_unit ? $s . ' تومان' : $s;
	}

	/** 1887436 => «۱٫۸ مگابایت». */
	public static function bytes( $b ) {
		$b     = max( 0, (int) $b );
		$units = array( 'بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت' );
		$i     = 0;
		$v     = (float) $b;
		while ( $v >= 1024 && $i < 3 ) {
			$v /= 1024;
			$i++;
		}
		$num = $i < 2 ? (string) (int) round( $v ) : rtrim( rtrim( number_format( $v, $i > 2 ? 2 : 1, '.', '' ), '0' ), '.' );
		return NP_Validator::to_persian_digits( str_replace( '.', '٫', $num ) ) . ' ' . $units[ $i ];
	}

	/** Persian relative time: «۵ دقیقه پیش». */
	public static function ago( $mysql_utc ) {
		$diff = max( 0, time() - (int) strtotime( $mysql_utc . ' UTC' ) );
		if ( $diff < 60 ) {
			return 'لحظاتی پیش';
		}
		$units = array( 2592000 => 'ماه', 86400 => 'روز', 3600 => 'ساعت', 60 => 'دقیقه' );
		foreach ( $units as $sec => $name ) {
			if ( $diff >= $sec ) {
				return NP_Validator::to_persian_digits( (int) floor( $diff / $sec ) ) . ' ' . $name . ' پیش';
			}
		}
		return '';
	}

	public static function now_utc() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Mask a phone number for logs: 0912***4567. */
	public static function mask_phone( $phone ) {
		return strlen( $phone ) >= 11 ? substr( $phone, 0, 4 ) . '***' . substr( $phone, -4 ) : $phone;
	}

	public static function status_label( $status ) {
		$labels = self::status_labels();
		return $labels[ $status ] ?? $status;
	}

	public static function status_labels() {
		return array(
			'pending'      => 'در انتظار بررسی',
			'processing'   => 'در حال پردازش',
			'needs_review' => 'نیازمند بررسی دستی',
			'approved'     => 'تأیید شده',
			'rejected'     => 'رد شده',
		);
	}
}

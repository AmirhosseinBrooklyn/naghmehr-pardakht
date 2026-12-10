<?php
/**
 * Private rejection links.
 *
 * Kavenegar templates must not carry free-text values, so the rejection SMS contains a
 * short code instead of the reason. The template text holds the fixed part of the link
 * (e.g. https://example.com/r/%token2) and the code completes it. The page shows the
 * reason, a button to submit a new receipt and a support link.
 *
 * Security:
 *  - 12-character base62 codes from random_bytes() (~71 bits), unique per rejection.
 *  - Only an HMAC of the code is used for lookup; an encrypted copy is kept so a failed SMS
 *    can be re-sent. Both are wiped when the link expires.
 *  - Lookups are rate limited per IP; unknown and expired codes get the same page.
 *  - After NP_Settings 'reject_link_days' (default 90) the code and the customer-facing
 *    reason are deleted by the daily cron.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Reject_Link {

	const QUERY_VAR = 'np_rl';
	const LENGTH    = 12;
	const ALPHABET  = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	public static function add_rewrite() {
		add_rewrite_rule( '^r/([A-Za-z0-9]{' . self::LENGTH . '})/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/** Cryptographically secure base62 code (rejection sampling, no modulo bias). */
	public static function generate() {
		$out = '';
		while ( strlen( $out ) < self::LENGTH ) {
			foreach ( str_split( random_bytes( 16 ) ) as $b ) {
				$n = ord( $b );
				if ( $n < 248 ) { // 248 = 62 * 4.
					$out .= self::ALPHABET[ $n % 62 ];
					if ( strlen( $out ) === self::LENGTH ) {
						break;
					}
				}
			}
		}
		return $out;
	}

	public static function is_valid_format( $code ) {
		return is_string( $code ) && 1 === preg_match( '/^[A-Za-z0-9]{' . self::LENGTH . '}$/', $code );
	}

	public static function hash( $code ) {
		return hash_hmac( 'sha256', 'np-reject-link|' . $code, wp_salt( 'auth' ) );
	}

	public static function days() {
		return max( 1, (int) NP_Settings::get( 'reject_link_days', 90 ) );
	}

	/**
	 * Database fields for a new link (stored together with the rejection).
	 *
	 * @return array{0:string,1:array} code, fields
	 */
	public static function new_fields() {
		global $wpdb;
		$r = NP_Installer::tables()['receipts'];
		do {
			$code = self::generate();
			$hash = self::hash( $code );
			$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE reject_token_hash = %s", $hash ) ); // phpcs:ignore
		} while ( $used );
		return array(
			$code,
			array(
				'reject_token_hash'   => $hash,
				'reject_token_enc'    => NP_Crypto::encrypt( $code ),
				'reject_link_expires' => gmdate( 'Y-m-d H:i:s', time() + self::days() * DAY_IN_SECONDS ),
			),
		);
	}

	/** Code of a receipt's live link, or ''. */
	public static function code_for( array $receipt ) {
		if ( empty( $receipt['reject_token_enc'] ) || empty( $receipt['reject_link_expires'] ) || $receipt['reject_link_expires'] < NP_Format::now_utc() ) {
			return '';
		}
		$code = NP_Crypto::decrypt( $receipt['reject_token_enc'] );
		return self::is_valid_format( $code ) ? $code : '';
	}

	public static function url( $code ) {
		if ( '' === $code ) {
			return '';
		}
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/r/' . $code );
		}
		return add_query_arg( self::QUERY_VAR, $code, home_url( '/' ) );
	}

	/** Fixed part of the link for the Kavenegar template text (code appended by the token). */
	public static function url_prefix() {
		return get_option( 'permalink_structure' ) ? home_url( '/r/' ) : add_query_arg( self::QUERY_VAR, '', home_url( '/' ) );
	}

	/** Receipt for a live code, or null. */
	public static function find( $code ) {
		if ( ! self::is_valid_format( $code ) ) {
			return null;
		}
		global $wpdb;
		$r   = NP_Installer::tables()['receipts'];
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $r WHERE reject_token_hash = %s AND status = 'rejected' AND reject_link_expires > %s LIMIT 1", self::hash( $code ), NP_Format::now_utc() ), ARRAY_A ); // phpcs:ignore
		return $row ? $row : null;
	}

	/** Cron: delete expired links together with the customer-facing reason. */
	public static function purge_expired() {
		global $wpdb;
		$r = NP_Installer::tables()['receipts'];
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE $r SET reject_token_hash = NULL, reject_token_enc = NULL, reject_link_expires = NULL, reject_reason_customer = NULL WHERE reject_link_expires IS NOT NULL AND reject_link_expires <= %s", NP_Format::now_utc() ) ); // phpcs:ignore
	}

	public static function support_url() {
		return (string) NP_Settings::get( 'support_url', '' );
	}

	public static function maybe_render() {
		$code = get_query_var( self::QUERY_VAR );
		if ( '' === $code || null === $code ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		add_filter( 'show_admin_bar', '__return_false', 99 );

		$receipt = null;
		$limited = ! NP_Rate_Limiter::hit( 'reject_link|' . NP_Rate_Limiter::ip_hash(), 30, 10 * MINUTE_IN_SECONDS );
		if ( ! $limited ) {
			$receipt = self::find( (string) $code );
		}
		status_header( $receipt ? 200 : ( $limited ? 429 : 404 ) );
		$items = $receipt ? NP_Repository::items( (int) $receipt['id'] ) : array();
		include NP_DIR . 'templates/standalone-reject.php';
		exit;
	}
}

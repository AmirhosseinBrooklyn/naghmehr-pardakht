<?php
/**
 * Simple fixed-window rate limiting backed by transients (object cache aware).
 * IP addresses are only stored as salted hashes.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Rate_Limiter {

	public static function client_ip() {
		// REMOTE_ADDR only: forwarded headers are client-controlled unless a trusted proxy rewrites them.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) apply_filters( 'np_client_ip', $ip );
	}

	public static function ip_hash() {
		$ip = self::client_ip();
		return $ip ? hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ) : '';
	}

	/**
	 * Register a hit and report whether the bucket is over its limit.
	 *
	 * @return bool true when allowed.
	 */
	public static function hit( $bucket, $limit, $window ) {
		$key   = 'np_rl_' . substr( hash( 'sha256', $bucket ), 0, 32 );
		$state = get_transient( $key );
		if ( ! is_array( $state ) || $state['reset'] < time() ) {
			$state = array(
				'count' => 0,
				'reset' => time() + (int) $window,
			);
		}
		$state['count']++;
		set_transient( $key, $state, max( 1, $state['reset'] - time() ) );
		return $state['count'] <= (int) $limit;
	}
}

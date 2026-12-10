<?php
/**
 * Authenticated encryption for the short-lived copy of the customer's chosen password.
 *
 * Why: the site owner requires the password to be (a) applied to an existing account on
 * approval and (b) included in the approval email/SMS. A one-way hash can do neither, so
 * the plaintext is kept encrypted with XSalsa20-Poly1305 (libsodium, bundled with WordPress
 * via sodium_compat) under a key derived from the site's secret salts. It is never logged
 * or displayed, is wiped on rejection, and is wiped NP_Crypto::RETENTION_DAYS after approval
 * by the daily cron (kept briefly so a failed SMS/email can be retried with it).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Crypto {

	const RETENTION_DAYS = 7;

	private static function key() {
		return hash_hmac( 'sha256', 'naghmeh-pardakht|password-vault|v1', wp_salt( 'secure_auth' ) . wp_salt( 'auth' ), true );
	}

	public static function encrypt( $plaintext ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( (string) $plaintext, $nonce, self::key() );
		return 'v1:' . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** @return string|null plaintext, or null when missing/tampered. */
	public static function decrypt( $stored ) {
		if ( ! is_string( $stored ) || 0 !== strpos( $stored, 'v1:' ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $plain ? null : $plain;
	}
}

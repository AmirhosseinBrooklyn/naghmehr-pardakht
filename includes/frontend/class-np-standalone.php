<?php
/**
 * Standalone customer page: a direct link (e.g. https://example.com/card-payment/)
 * that renders only the bank card and the receipt form | no theme header, footer, menus,
 * popups or WooCommerce page chrome.
 *
 * The theme's <head> styles can optionally be loaded so the page inherits the site's
 * font (YekanBakh) and base typography; footer hooks are never run, so widgets and
 * popups injected in wp_footer do not appear.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Standalone {

	const QUERY_VAR = 'np_receipt_form';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	public static function slug() {
		$slug = sanitize_title( (string) NP_Settings::get( 'standalone_slug', 'card-payment' ) );
		return '' !== $slug ? $slug : 'card-payment';
	}

	public static function add_rewrite() {
		add_rewrite_rule( '^' . preg_quote( self::slug(), '/' ) . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/** Public URL to share with customers. Works with and without pretty permalinks. */
	public static function url() {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( user_trailingslashit( self::slug() ) );
		}
		return add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
	}

	public static function maybe_render() {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		nocache_headers();
		status_header( 200 );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: same-origin', true );
		add_filter( 'show_admin_bar', '__return_false', 99 );
		include NP_DIR . 'templates/standalone-form.php';
		exit;
	}
}

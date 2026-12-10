<?php
/**
 * Toman <-> WooCommerce store currency mapping.
 *
 * All amounts inside the plugin are stored as integer Tomans. The store currency is read
 * from WooCommerce (get_woocommerce_currency()) and mapped explicitly:
 *   IRT (Toman)        => 1 store unit per Toman
 *   IRR (Rial)         => 10 store units per Toman
 *   IRHT (Hezar Toman) => 0.001 (Persian WooCommerce add-on currency)
 *   IRHR (Hezar Rial)  => 0.01  (Persian WooCommerce add-on currency)
 * Any other currency requires the administrator to choose the manual mode with an
 * explicit multiplier; otherwise approvals are blocked rather than guessed.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Currency {

	const KNOWN = array(
		'IRT'  => '1',
		'IRR'  => '10',
		'IRHT' => '0.001',
		'IRHR' => '0.01',
	);

	public static function store_currency() {
		return function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
	}

	/**
	 * Store units per one Toman, as a decimal string, or '' when unknown.
	 */
	public static function multiplier() {
		if ( 'manual' === NP_Settings::get( 'currency_mode' ) ) {
			return (string) NP_Settings::get( 'currency_multiplier', '1' );
		}
		$cur = self::store_currency();
		return self::KNOWN[ $cur ] ?? '';
	}

	public static function is_configured() {
		return '' !== self::multiplier();
	}

	public static function describe() {
		$cur  = self::store_currency();
		$mult = self::multiplier();
		if ( '' === $mult ) {
			return sprintf( 'واحد پول فروشگاه «%s» است و نگاشت خودکار برای آن تعریف نشده؛ لطفاً حالت دستی و ضریب تبدیل را تنظیم کنید.', $cur );
		}
		return sprintf( 'واحد پول فروشگاه: %s | هر ۱ تومان = %s واحد پول فروشگاه.', $cur ? $cur : 'نامشخص', $mult );
	}

	/** Convert integer Tomans to a store-currency amount rounded to the store's decimals. */
	public static function toman_to_store( $toman ) {
		$mult = self::multiplier();
		if ( '' === $mult ) {
			return null;
		}
		$dp = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 0;
		if ( function_exists( 'bcmul' ) ) {
			return round( (float) bcmul( (string) (int) $toman, $mult, 6 ), $dp );
		}
		return round( (int) $toman * (float) $mult, $dp );
	}

	/** Convert a store-currency price to integer Tomans (rounded half-up). */
	public static function store_to_toman( $amount ) {
		$mult = (float) self::multiplier();
		if ( $mult <= 0 ) {
			return null;
		}
		return (int) round( (float) $amount / $mult );
	}
}

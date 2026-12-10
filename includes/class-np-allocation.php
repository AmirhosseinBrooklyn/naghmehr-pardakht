<?php
/**
 * Payment allocation across selected products (integer arithmetic only).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Allocation {

	/**
	 * Split $total equally across $count products; the rounding remainder goes to the last one.
	 *
	 * @return int[]
	 */
	public static function equal_split( $total, $count ) {
		$total = (int) $total;
		$count = (int) $count;
		if ( $count <= 0 ) {
			return array();
		}
		$share  = intdiv( $total, $count );
		$result = array_fill( 0, $count, $share );
		$result[ $count - 1 ] += $total - ( $share * $count );
		return $result;
	}

	/**
	 * Check a set of allocations against the verified total and each product's price.
	 *
	 * @param int   $total Verified deposited amount (Toman).
	 * @param array $items Each: product_name, price_toman, allocated_toman.
	 * @return string[] Persian problem descriptions (empty when consistent).
	 */
	public static function problems( $total, array $items ) {
		$problems = array();
		$sum      = 0;
		foreach ( $items as $item ) {
			$alloc = (int) $item['allocated_toman'];
			$sum  += $alloc;
			if ( $alloc < 0 ) {
				$problems[] = sprintf( 'سهم «%s» نمی‌تواند منفی باشد.', $item['product_name'] );
			}
			// A zero price means "price = whatever was paid": no discount and no upper limit.
			if ( (int) $item['price_toman'] > 0 && $alloc > (int) $item['price_toman'] ) {
				$problems[] = sprintf(
					'سهم پرداختی «%1$s» (%2$s) از قیمت اصلی آن (%3$s) بیشتر است. لطفاً تخصیص را اصلاح کنید؛ تخفیف منفی یا اعتبار مشتری ساخته نمی‌شود.',
					$item['product_name'],
					NP_Format::toman( $alloc ),
					NP_Format::toman( $item['price_toman'] )
				);
			}
		}
		if ( $sum !== (int) $total ) {
			$problems[] = sprintf( 'جمع تخصیص‌ها (%1$s) با مبلغ واریزی تأییدشده (%2$s) برابر نیست.', NP_Format::toman( $sum ), NP_Format::toman( $total ) );
		}
		return $problems;
	}
}

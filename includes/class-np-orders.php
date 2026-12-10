<?php
/**
 * WooCommerce order creation for approved receipts (CRUD API only, HPOS compatible).
 *
 * Each product is added at its original price (line subtotal) and the verified allocation
 * becomes the line total; WooCommerce records the difference as the line discount and
 * calculate_totals() reports it in the order's discount total. No coupons are created and
 * product prices are never modified.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Orders {

	const META_UID = '_np_receipt_uid';
	const META_ID  = '_np_receipt_id';

	/** Find an order already created for this receipt (idempotency guard). */
	public static function find_existing( $receipt_uid ) {
		if ( '' === (string) $receipt_uid ) {
			return 0;
		}
		// 'transaction_id' is a core order query var on both HPOS and posts storage
		// (custom meta_query is ignored by the legacy posts data store).
		$orders = wc_get_orders(
			array(
				'limit'          => 5,
				'transaction_id' => $receipt_uid,
				'status'         => array_keys( wc_get_order_statuses() ),
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( self::META_UID ) === $receipt_uid ) {
				return (int) $order->get_id();
			}
		}
		return 0;
	}

	/**
	 * Re-validate products, prices and allocations before any write happens.
	 *
	 * @return array{lines:array,problems:string[]}
	 */
	public static function prepare_lines( array $receipt, array $items ) {
		$problems = array();
		$lines    = array();
		if ( ! NP_Currency::is_configured() ) {
			$problems[] = NP_Currency::describe();
			return compact( 'lines', 'problems' );
		}
		$check = array();
		foreach ( $items as $item ) {
			$product = wc_get_product( (int) $item['product_id'] );
			if ( ! NP_Products::is_eligible( $product ) ) {
				$problems[] = sprintf( 'دوره «%s» دیگر منتشرشده یا قابل خرید نیست.', $item['product_name'] );
				continue;
			}
			$price   = NP_Products::price_toman( $product );
			$lines[] = array(
				'product'         => $product,
				'price_toman'     => $price,
				'allocated_toman' => (int) $item['allocated_toman'],
				'name'            => $item['product_name'],
				'price_changed'   => $price !== (int) $item['price_toman'],
			);
			$check[] = array(
				'product_name'    => $item['product_name'],
				'price_toman'     => $price,
				'allocated_toman' => (int) $item['allocated_toman'],
			);
		}
		if ( ! $items ) {
			$problems[] = 'هیچ دوره‌ای برای این رسید ثبت نشده است.';
		}
		$problems = array_merge( $problems, NP_Allocation::problems( (int) $receipt['amount_toman'], $check ) );
		return compact( 'lines', 'problems' );
	}

	/** Tax rates applying to a product for the order's tax location. */
	private static function rates_for( WC_Product $product, $country ) {
		if ( ! wc_tax_enabled() || 'taxable' !== $product->get_tax_status() ) {
			return array();
		}
		$based_on = get_option( 'woocommerce_tax_based_on' );
		if ( 'base' === $based_on || '' === $country ) {
			return WC_Tax::get_base_tax_rates( $product->get_tax_class() );
		}
		return WC_Tax::find_rates(
			array(
				'country'   => $country,
				'tax_class' => $product->get_tax_class(),
			)
		);
	}

	/** Net (tax exclusive) part of a gross amount. */
	private static function net_of( $gross, array $rates ) {
		if ( ! $rates ) {
			return $gross;
		}
		$taxes = WC_Tax::calc_tax( $gross, $rates, true );
		return $gross - array_sum( $taxes );
	}

	/**
	 * Create the paid order.
	 *
	 * @return int|WP_Error order id
	 */
	public static function create( array $receipt, array $lines, $user_id, $account_email ) {
		$country  = $receipt['is_overseas'] ? '' : 'IR';
		$expected = NP_Currency::toman_to_store( (int) $receipt['amount_toman'] );
		$dp       = wc_get_price_decimals();

		try {
			$order = wc_create_order(
				array(
					'customer_id' => (int) $user_id,
					'created_via' => 'naghmehr-pardakht',
				)
			);
			if ( is_wp_error( $order ) ) {
				return new WP_Error( 'np_order', 'ساخت سفارش ووکامرس ناموفق بود: ' . $order->get_error_message() );
			}

			$order->set_currency( get_woocommerce_currency() );
			$order->set_prices_include_tax( wc_prices_include_tax() );
			$order->set_billing_first_name( $receipt['first_name'] );
			$order->set_billing_last_name( $receipt['last_name'] );
			$order->set_billing_email( $account_email );
			if ( $receipt['phone'] ) {
				$order->set_billing_phone( $receipt['phone'] );
			}
			if ( $country ) {
				$order->set_billing_country( $country );
			}
			$order->set_payment_method( 'np_card_to_card' );
			$order->set_payment_method_title( 'کارت به کارت (نغمه‌پرداخت)' );
			$order->update_meta_data( self::META_UID, $receipt['receipt_uid'] );
			$order->update_meta_data( self::META_ID, (int) $receipt['id'] );
			// Set immediately so find_existing() can detect this order even if a later step fails.
			$order->set_transaction_id( $receipt['receipt_uid'] );
			$order->save();

			foreach ( $lines as $line ) {
				/** @var WC_Product $product */
				$product   = $line['product'];
				$rates     = self::rates_for( $product, $country );
				// Zero-priced product: the paid allocation is the price (no discount line).
				$orig      = NP_Currency::toman_to_store( (int) $line['price_toman'] > 0 ? $line['price_toman'] : $line['allocated_toman'] );
				$alloc     = NP_Currency::toman_to_store( $line['allocated_toman'] );
				// The customer paid a gross amount. When catalogue prices exclude tax the
				// original price is already net; otherwise strip the included tax.
				$subtotal  = wc_prices_include_tax() ? self::net_of( $orig, $rates ) : $orig;
				$total     = self::net_of( $alloc, $rates );
				$item      = new WC_Order_Item_Product();
				$item->set_product( $product );
				$item->set_quantity( 1 );
				$item->set_subtotal( wc_format_decimal( $subtotal ) );
				$item->set_total( wc_format_decimal( $total ) );
				$item->add_meta_data( '_np_allocated_toman', (int) $line['allocated_toman'], true );
				$item->add_meta_data( '_np_original_price_toman', (int) $line['price_toman'], true );
				$order->add_item( $item );
			}

			$order->calculate_totals( true );

			// Reconcile: the order total must equal the verified payment exactly.
			$diff = round( (float) $expected - (float) $order->get_total(), $dp );
			if ( 0.0 !== (float) $diff && wc_tax_enabled() ) {
				// Absorb sub-unit tax rounding on the last line once, then re-check.
				$items = $order->get_items();
				$last  = end( $items );
				if ( $last && abs( $diff ) <= count( $items ) ) {
					$last->set_total( wc_format_decimal( (float) $last->get_total() + $diff ) );
					$last->save();
					$order->calculate_totals( true );
					$diff = round( (float) $expected - (float) $order->get_total(), $dp );
				}
			}
			if ( 0.0 !== (float) $diff ) {
				$total_now = $order->get_total();
				$order->delete( true );
				return new WP_Error(
					'np_reconcile',
					sprintf(
						'جمع سفارش (%1$s) با مبلغ تأییدشده (%2$s) در واحد پول فروشگاه برابر نشد (احتمالاً به دلیل تنظیمات مالیات). سفارش ساخته نشد و رسید برای بررسی مالی دستی علامت‌گذاری شد.',
						wc_format_decimal( $total_now, $dp ),
						wc_format_decimal( $expected, $dp )
					)
				);
			}

			$order->add_order_note(
				sprintf(
					"سفارش توسط نغمه‌پرداخت از رسید %1\$s ساخته شد.\nمبلغ واریزی تأییدشده: %2\$s\nتخفیف سطری (اختلاف قیمت اصلی و مبلغ پرداختی): %3\$s",
					$receipt['receipt_uid'],
					NP_Format::toman( $receipt['amount_toman'] ),
					wp_strip_all_tags( wc_price( $order->get_discount_total(), array( 'currency' => $order->get_currency() ) ) )
				)
			);
			$order->set_transaction_id( $receipt['receipt_uid'] );
			$order->save();

			// Marks the order paid (date paid, stock, download permissions, standard hooks).
			$order->payment_complete( $receipt['receipt_uid'] );

			$target = (string) NP_Settings::get( 'order_status', 'completed' );
			$order  = wc_get_order( $order->get_id() );
			if ( $order && $target !== $order->get_status() ) {
				$order->update_status( $target, 'وضعیت مطابق تنظیمات نغمه‌پرداخت اعمال شد.' );
			}
			return (int) $order->get_id();
		} catch ( Throwable $e ) {
			if ( isset( $order ) && $order instanceof WC_Order && $order->get_id() && ! $order->is_paid() ) {
				$order->delete( true );
			}
			return new WP_Error( 'np_order', 'ساخت سفارش ووکامرس با خطا مواجه شد: ' . $e->getMessage() );
		}
	}
}

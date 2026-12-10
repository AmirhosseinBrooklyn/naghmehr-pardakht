<?php
/**
 * WooCommerce product eligibility and the customer-visible product list.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Products {

	/** Product types that can be added to an order as a single line without variations. */
	public static function eligible_types() {
		return apply_filters( 'np_eligible_product_types', array( 'simple', 'course', 'subscription' ) );
	}

	/**
	 * @param WC_Product|false|null $product
	 */
	public static function is_eligible( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		if ( 'publish' !== $product->get_status() ) {
			return false;
		}
		if ( ! in_array( $product->get_type(), self::eligible_types(), true ) ) {
			return false;
		}
		// Free / zero-priced products are allowed: their price is whatever the customer paid.
		$price = $product->get_price();
		return '' === $price || (float) $price >= 0;
	}

	/** WooCommerce price (store currency) in integer Tomans; empty price counts as 0. */
	public static function wc_price_toman( WC_Product $product ) {
		return (int) NP_Currency::store_to_toman( (float) $product->get_price() );
	}

	/**
	 * Effective original price in Tomans: the admin's display-price override when set,
	 * otherwise the WooCommerce price. Used for display, allocation checks and the order
	 * line subtotal (the WooCommerce product price itself is never modified).
	 */
	public static function price_toman( WC_Product $product ) {
		$o = NP_Settings::product_override( $product->get_id() );
		return null !== $o['price'] ? max( 0, (int) $o['price'] ) : self::wc_price_toman( $product );
	}

	public static function display_name( WC_Product $product ) {
		$o = NP_Settings::product_override( $product->get_id() );
		return '' !== $o['name'] ? $o['name'] : wp_strip_all_tags( $product->get_name() );
	}

	public static function display_image( WC_Product $product, $size = 'thumbnail' ) {
		$o  = NP_Settings::product_override( $product->get_id() );
		$id = $o['image_id'] ? $o['image_id'] : (int) $product->get_image_id();
		return $id ? (string) wp_get_attachment_image_url( $id, $size ) : '';
	}

	/**
	 * Customer-visible products, in configured order.
	 *
	 * @return array[] id, name, price_toman
	 */
	public static function visible_for_form( $for_display = true ) {
		if ( ! function_exists( 'wc_get_product' ) || ! NP_Currency::is_configured() ) {
			return array();
		}
		$out = array();
		foreach ( NP_Settings::visible_products() as $id ) {
			$p = wc_get_product( $id );
			if ( ! self::is_eligible( $p ) ) {
				continue;
			}
			$hide  = $for_display && NP_Settings::product_override( $p->get_id() )['hide_price'];
			$out[] = array(
				'id'          => $p->get_id(),
				'name'        => self::display_name( $p ),
				// Hidden prices never reach the page; server-side callers pass $for_display = false.
				'price_toman' => $hide ? null : self::price_toman( $p ),
				'hide_price'  => $hide,
				'image'       => self::display_image( $p ),
			);
		}
		return $out;
	}

	/**
	 * Admin product search (published products only, paginated).
	 */
	public static function admin_search( $search, $filter, $page, $per_page = 20 ) {
		$visible = NP_Settings::visible_products();
		$args    = array(
			'status'   => 'publish',
			'limit'    => $per_page,
			'page'     => max( 1, (int) $page ),
			'orderby'  => 'title',
			'order'    => 'ASC',
			'paginate' => true,
			'type'     => self::eligible_types(),
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( 'enabled' === $filter ) {
			$args['include'] = $visible ? $visible : array( 0 );
		} elseif ( 'disabled' === $filter && $visible ) {
			$args['exclude'] = $visible;
		}
		$res  = wc_get_products( $args );
		$rows = array();
		foreach ( $res->products as $p ) {
			$rows[] = array(
				'id'       => $p->get_id(),
				'name'     => wp_strip_all_tags( $p->get_name() ),
				'price'    => NP_Currency::is_configured() ? NP_Format::toman( self::wc_price_toman( $p ) ) : wp_strip_all_tags( wc_price( (float) $p->get_price() ) ),
				'eligible' => self::is_eligible( $p ),
				'visible'  => in_array( $p->get_id(), $visible, true ),
				'edit'     => get_edit_post_link( $p->get_id(), 'raw' ),
			);
		}
		return array(
			'rows'  => $rows,
			'total' => (int) $res->total,
			'pages' => (int) $res->max_num_pages,
		);
	}

	/**
	 * Enabled products in display order with their overrides (admin "selected" list).
	 *
	 * @return array[]
	 */
	public static function selected_for_admin() {
		$out = array();
		foreach ( NP_Settings::visible_products() as $id ) {
			$p = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			if ( ! $p ) {
				continue;
			}
			$o     = NP_Settings::product_override( $id );
			$out[] = array(
				'id'          => $id,
				'wc_name'     => wp_strip_all_tags( $p->get_name() ),
				'wc_price'    => NP_Currency::is_configured() ? self::wc_price_toman( $p ) : 0,
				'wc_image'    => $p->get_image_id() ? (string) wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '',
				'name'        => $o['name'],
				'price'       => null === $o['price'] ? '' : (string) $o['price'],
				'image_id'    => $o['image_id'],
				'hide_price'  => $o['hide_price'],
				'image'       => $o['image_id'] ? (string) wp_get_attachment_image_url( $o['image_id'], 'thumbnail' ) : '',
				'eligible'    => self::is_eligible( $p ),
				'edit'        => get_edit_post_link( $id, 'raw' ),
			);
		}
		return $out;
	}
}

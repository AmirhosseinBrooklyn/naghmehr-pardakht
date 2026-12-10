<?php
/**
 * Aggregated financial analytics computed in SQL (no full-table loads into PHP).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Analytics {

	/**
	 * @param array $f status, date_from, date_to (Y-m-d), product_id, reviewer_id, amount_min, amount_max
	 */
	public static function report( array $f ) {
		global $wpdb;
		$t = NP_Installer::tables();
		list( $where, $args ) = NP_Repository::build_where( $f, 'r' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by_status = $wpdb->get_results(
			$wpdb->prepare( "SELECT r.status, COUNT(*) AS cnt, COALESCE(SUM(r.amount_toman),0) AS total FROM {$t['receipts']} r WHERE $where GROUP BY r.status", $args ),
			ARRAY_A
		);
		$counts = array_fill_keys( array_keys( NP_Format::status_labels() ), 0 );
		$sums   = $counts;
		$all    = 0;
		$all_amount = 0;
		foreach ( $by_status as $row ) {
			$counts[ $row['status'] ] = (int) $row['cnt'];
			$sums[ $row['status'] ]   = (int) $row['total'];
			$all                     += (int) $row['cnt'];
			$all_amount              += (int) $row['total'];
		}

		$approved = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS cnt, COALESCE(SUM(r.amount_toman),0) AS total, COALESCE(AVG(r.amount_toman),0) AS avg_amount,
				        COUNT(DISTINCT r.user_id) AS customers, COALESCE(SUM(r.account_created),0) AS new_accounts, COUNT(r.order_id) AS orders
				 FROM {$t['receipts']} r WHERE $where AND r.status = 'approved'",
				$args
			),
			ARRAY_A
		);

		$top = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.product_id, MAX(i.product_name) AS name, COUNT(*) AS cnt,
				        COALESCE(SUM(CASE WHEN r.status='approved' THEN i.allocated_toman ELSE 0 END),0) AS revenue
				 FROM {$t['items']} i INNER JOIN {$t['receipts']} r ON r.id = i.receipt_id
				 WHERE $where GROUP BY i.product_id ORDER BY cnt DESC, revenue DESC LIMIT 10",
				$args
			),
			ARRAY_A
		);

		$offset = (int) ( wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) ) );
		$series = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(DATE_ADD(r.submitted_at, INTERVAL %d SECOND)) AS d, COUNT(*) AS submitted,
				        SUM(r.status='approved') AS approved,
				        COALESCE(SUM(CASE WHEN r.status='approved' THEN r.amount_toman ELSE 0 END),0) AS amount
				 FROM {$t['receipts']} r WHERE $where GROUP BY d ORDER BY d ASC LIMIT 400",
				array_merge( array( $offset ), $args )
			),
			ARRAY_A
		);

		$reviewers = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.reviewer_id, MAX(r.reviewer_label) AS label, COUNT(*) AS cnt, SUM(r.status='approved') AS approved, SUM(r.status='rejected') AS rejected
				 FROM {$t['receipts']} r WHERE $where AND r.reviewer_id IS NOT NULL
				 GROUP BY r.reviewer_id, CASE WHEN r.reviewer_id = 0 THEN COALESCE(r.reviewer_label, '') ELSE '' END ORDER BY cnt DESC LIMIT 20",
				$args
			),
			ARRAY_A
		);
		// phpcs:enable

		foreach ( $series as &$s ) {
			list( $jy, $jm, $jd ) = NP_Format::gregorian_to_jalali( (int) substr( $s['d'], 0, 4 ), (int) substr( $s['d'], 5, 2 ), (int) substr( $s['d'], 8, 2 ) );
			$s['label']     = NP_Validator::to_persian_digits( sprintf( '%02d/%02d', $jm, $jd ) );
			$s['submitted'] = (int) $s['submitted'];
			$s['approved']  = (int) $s['approved'];
			$s['amount']    = (int) $s['amount'];
		}
		unset( $s );
		foreach ( $reviewers as &$rv ) {
			$u          = (int) $rv['reviewer_id'] ? get_userdata( (int) $rv['reviewer_id'] ) : false;
			$rv['name'] = self::reviewer_name( $u, (string) $rv['label'], (int) $rv['reviewer_id'] );
		}
		unset( $rv );
		foreach ( $top as &$tp ) {
			$tp['cnt']         = (int) $tp['cnt'];
			$tp['revenue_fmt'] = NP_Format::toman( $tp['revenue'] );
		}
		unset( $tp );

		$pending = $counts['pending'] + $counts['needs_review'] + $counts['processing'];
		return array(
			'cards'     => array(
				array( 'key' => 'total', 'label' => 'کل رسیدهای ثبت‌شده', 'value' => NP_Validator::to_persian_digits( number_format( $all ) ), 'sub' => NP_Format::toman( $all_amount ) ),
				array( 'key' => 'approved', 'label' => 'رسیدهای تأییدشده', 'value' => NP_Validator::to_persian_digits( number_format( $counts['approved'] ) ) ),
				array( 'key' => 'rejected', 'label' => 'رسیدهای ردشده', 'value' => NP_Validator::to_persian_digits( number_format( $counts['rejected'] ) ) ),
				array( 'key' => 'pending', 'label' => 'در انتظار بررسی', 'value' => NP_Validator::to_persian_digits( number_format( $pending ) ), 'sub' => $counts['needs_review'] ? NP_Validator::to_persian_digits( $counts['needs_review'] ) . ' مورد نیازمند بررسی دستی' : '' ),
				array( 'key' => 'deposited', 'label' => 'جمع پرداخت‌های تأییدشده', 'value' => NP_Format::toman( $approved['total'] ) ),
				array( 'key' => 'avg', 'label' => 'میانگین مبلغ پرداخت', 'value' => NP_Format::toman( round( (float) $approved['avg_amount'] ) ) ),
				array( 'key' => 'customers', 'label' => 'مشتریان ثبت‌شده', 'value' => NP_Validator::to_persian_digits( number_format( (int) $approved['customers'] ) ), 'sub' => NP_Validator::to_persian_digits( (int) $approved['new_accounts'] ) . ' حساب جدید' ),
				array( 'key' => 'orders', 'label' => 'سفارش‌های ووکامرس ساخته‌شده', 'value' => NP_Validator::to_persian_digits( number_format( (int) $approved['orders'] ) ) ),
			),
			'status'    => array_map(
				static function ( $k ) use ( $counts ) {
					return array( 'key' => $k, 'label' => NP_Format::status_label( $k ), 'value' => $counts[ $k ] );
				},
				array( 'approved', 'pending', 'needs_review', 'rejected' )
			),
			'top'       => $top,
			'series'    => $series,
			'reviewers' => $reviewers,
		);
	}

	/** Display name for a reviewer: WP user, direct-link login label, or system. */
	public static function reviewer_name( $user, $label, $id ) {
		if ( $user ) {
			return $user->display_name;
		}
		if ( '' !== trim( $label ) ) {
			return $label;
		}
		return $id ? 'کاربر حذف‌شده' : 'پنل لینک مستقیم';
	}

	/** Reviewers who have made at least one decision (for the filter dropdown). */
	public static function reviewer_options() {
		global $wpdb;
		$t   = NP_Installer::tables();
		$ids = $wpdb->get_col( "SELECT DISTINCT reviewer_id FROM {$t['receipts']} WHERE reviewer_id IS NOT NULL" ); // phpcs:ignore
		$out = array();
		foreach ( $ids as $id ) {
			$u = get_userdata( (int) $id );
			$out[ (int) $id ] = self::reviewer_name( $u, '', (int) $id );
		}
		foreach ( get_users( array( 'role__in' => array( NP_ROLE_REVIEWER ), 'fields' => array( 'ID', 'display_name' ), 'number' => 100 ) ) as $u ) {
			$out[ (int) $u->ID ] = $u->display_name;
		}
		return $out;
	}
}

<?php
/**
 * Financial reviewer portal (direct link via NP_Portal_Gate, or [naghmeh_pardakht_portal]).
 *
 * Layout: 1) unreviewed receipts as cards (newest first), 2) reviewed receipts and
 * customers with filters/search, 3) statistics. Every endpoint requires NP_Portal_Gate
 * authorisation (gate session or WP reviewer capability) plus a CSRF token.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Portal {

	const NONCE = 'np_portal';

	/** Shortcode: same app inside a theme page (WordPress login or gate session). */
	public static function shortcode() {
		wp_enqueue_style( 'np-front' );
		nocache_headers();
		if ( ! NP_Portal_Gate::can_review() ) {
			if ( is_user_logged_in() ) {
				return '<div class="np-root"><div class="np-card np-denied"><h3>دسترسی غیرمجاز</h3><p>حساب کاربری شما مجوز مشاهده پنل بررسی رسیدها را ندارد.</p><a class="np-btn np-btn--ghost" href="' . esc_url( wp_logout_url( get_permalink() ) ) . '">خروج از حساب</a></div></div>';
			}
			ob_start();
			include NP_DIR . 'templates/portal-login.php';
			return ob_get_clean();
		}
		return self::app_html();
	}

	/** Enqueue + localize the app and return its markup. */
	public static function app_html() {
		wp_enqueue_style( 'np-front' );
		wp_enqueue_script( 'np-portal' );
		wp_localize_script(
			'np-portal',
			'NPPortal',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => NP_Portal_Gate::csrf_token(),
				'statuses' => NP_Format::status_labels(),
				'openUid'  => isset( $_GET['receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['receipt'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			)
		);
		$np_actor  = NP_Portal_Gate::current();
		$np_logout = NP_Portal_Gate::logout_url();
		ob_start();
		include NP_DIR . 'templates/portal.php';
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ guard */

	private static function guard() {
		nocache_headers();
		if ( ! NP_Portal_Gate::can_review() ) {
			wp_send_json_error( array( 'message' => 'نشست شما منقضی شده است. لطفاً دوباره وارد شوید.', 'relogin' => true ), 401 );
		}
		if ( ! NP_Portal_Gate::verify_csrf( isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_send_json_error( array( 'message' => 'نشست صفحه منقضی شده است. لطفاً صفحه را بازخوانی کنید.' ), 403 );
		}
		$who = NP_Portal_Gate::current();
		if ( ! NP_Rate_Limiter::hit( 'portal_ajax|' . $who['type'] . $who['id'] . '|' . NP_Rate_Limiter::ip_hash(), 600, 10 * MINUTE_IN_SECONDS ) ) {
			wp_send_json_error( array( 'message' => 'تعداد درخواست‌ها بیش از حد است؛ چند دقیقه صبر کنید.' ), 429 );
		}
	}

	private static function req( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default; // phpcs:ignore
	}

	private static function user_name( $id, $label = '' ) {
		static $cache = array();
		$id = (int) $id;
		if ( ! $id ) {
			return (string) $label;
		}
		if ( ! isset( $cache[ $id ] ) ) {
			$u            = get_userdata( $id );
			$cache[ $id ] = $u ? $u->display_name : ( '#' . $id );
		}
		return $cache[ $id ];
	}

	private static function image_url( array $r, $download = false ) {
		if ( empty( $r['image_path'] ) ) {
			return '';
		}
		$args = array(
			'action' => 'np_receipt_image',
			'id'     => (int) $r['id'],
			'nonce'  => NP_Portal_Gate::csrf_token(),
		);
		if ( $download ) {
			$args['download'] = 1;
		}
		return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
	}

	/** Product names per receipt for a list of receipt ids. */
	private static function names_for( array $ids ) {
		global $wpdb;
		$names = array();
		$ids   = array_map( 'intval', $ids );
		if ( ! $ids ) {
			return $names;
		}
		$t    = NP_Installer::tables();
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT receipt_id, product_name, price_toman, allocated_toman FROM {$t['items']} WHERE receipt_id IN ($in) ORDER BY sort_order", $ids ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $row ) {
			$names[ (int) $row['receipt_id'] ][] = $row;
		}
		return $names;
	}

	/** Compact card data. */
	private static function card( array $r, array $items ) {
		return array(
			'id'        => (int) $r['id'],
			'uid'       => $r['receipt_uid'],
			'status'    => $r['status'],
			'name'      => trim( $r['first_name'] . ' ' . $r['last_name'] ),
			'phone'     => $r['phone'],
			'email'     => $r['email'],
			'overseas'  => (bool) $r['is_overseas'],
			'amount'    => NP_Format::toman( $r['amount_toman'] ),
			'products'  => array_map(
				static function ( $i ) {
					return array(
						'name'      => $i['product_name'],
						'price'     => NP_Format::toman( $i['price_toman'] ),
						'allocated' => NP_Format::toman( $i['allocated_toman'] ),
					);
				},
				$items
			),
			'submitted' => NP_Format::jdate( $r['submitted_at'] ),
			'ago'       => NP_Format::ago( $r['submitted_at'] ),
			'reviewer'  => self::user_name( $r['reviewer_id'] ?? 0, $r['reviewer_label'] ?? '' ),
			'decided'   => ! empty( $r['decided_at'] ) ? NP_Format::jdate( $r['decided_at'] ) : '',
			'flag'      => (string) ( $r['flag_reason'] ?? '' ),
			'order_id'  => ! empty( $r['order_id'] ) ? (int) $r['order_id'] : null,
			'image'     => self::image_url( $r ),
			'download'  => self::image_url( $r, true ),
		);
	}

	/* ------------------------------------------------------------------ lists */

	/** Unreviewed receipts (pending + needs manual review), newest first. */
	public static function ajax_queue() {
		self::guard();
		global $wpdb;
		$t    = NP_Installer::tables();
		$page = max( 1, absint( self::req( 'page', 1 ) ) );
		$per  = 12;
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['receipts']} WHERE status IN ('pending','needs_review','processing')" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['receipts']} WHERE status IN ('pending','needs_review','processing') ORDER BY submitted_at DESC, id DESC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ), ARRAY_A ); // phpcs:ignore
		$names = self::names_for( wp_list_pluck( $rows, 'id' ) );
		$out   = array();
		foreach ( $rows as $r ) {
			$out[] = self::card( $r, $names[ (int) $r['id'] ] ?? array() );
		}
		wp_send_json_success( array( 'rows' => $out, 'total' => $total, 'pages' => (int) ceil( $total / $per ), 'page' => $page ) );
	}

	/** Reviewed receipts (approved / rejected) with filters. */
	public static function ajax_history() {
		self::guard();
		$status  = sanitize_key( self::req( 'status' ) );
		$filters = array(
			'status'    => in_array( $status, array( 'approved', 'rejected' ), true ) ? $status : '',
			'search'    => sanitize_text_field( self::req( 'search' ) ),
			'date_from' => NP_Format::parse_jalali_date( sanitize_text_field( self::req( 'date_from' ) ) ),
			'date_to'   => NP_Format::parse_jalali_date( sanitize_text_field( self::req( 'date_to' ) ) ),
		);
		if ( '' === $filters['status'] ) {
			$filters['decided_only'] = true;
		}
		$page   = max( 1, absint( self::req( 'page', 1 ) ) );
		$result = NP_Repository::search( $filters, $page, 15 );
		$names  = self::names_for( wp_list_pluck( $result['rows'], 'id' ) );
		$out    = array();
		foreach ( $result['rows'] as $r ) {
			$out[] = self::card( $r, $names[ (int) $r['id'] ] ?? array() );
		}
		wp_send_json_success( array( 'rows' => $out, 'total' => $result['total'], 'pages' => (int) ceil( $result['total'] / 15 ), 'page' => $page ) );
	}

	/** Customers (grouped approved receipts). */
	public static function ajax_customers() {
		self::guard();
		global $wpdb;
		$t      = NP_Installer::tables();
		$page   = max( 1, absint( self::req( 'page', 1 ) ) );
		$per    = 15;
		$search = NP_Validator::normalize_digits( sanitize_text_field( self::req( 'search' ) ) );
		$where  = "status = 'approved'";
		$args   = array();
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= " AND (phone LIKE %s OR email LIKE %s OR CONCAT(first_name,' ',last_name) LIKE %s)";
			$args   = array( $like, $like, $like );
		}
		$group = "COALESCE(NULLIF(user_id,0), CONCAT(phone,'|',email))";
		// phpcs:disable WordPress.DB.PreparedSQL
		$count_sql = "SELECT COUNT(*) FROM (SELECT 1 FROM {$t['receipts']} WHERE $where GROUP BY $group) x";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );
		$list_sql  = "SELECT MAX(user_id) AS user_id, MAX(first_name) AS first_name, MAX(last_name) AS last_name, MAX(phone) AS phone, MAX(email) AS email,
		                     COUNT(*) AS receipts, SUM(amount_toman) AS paid, MAX(decided_at) AS last_paid, MAX(is_overseas) AS overseas
		              FROM {$t['receipts']} WHERE $where GROUP BY $group ORDER BY last_paid DESC LIMIT %d OFFSET %d";
		$rows      = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		$out = array();
		foreach ( $rows as $c ) {
			$u     = $c['user_id'] ? get_userdata( (int) $c['user_id'] ) : null;
			$out[] = array(
				'name'      => trim( $c['first_name'] . ' ' . $c['last_name'] ),
				'phone'     => $c['phone'],
				'email'     => $u ? $u->user_email : $c['email'],
				'username'  => $u ? $u->user_login : '',
				'overseas'  => (bool) $c['overseas'],
				'receipts'  => (int) $c['receipts'],
				'paid'      => NP_Format::toman( $c['paid'] ),
				'last_paid' => NP_Format::jdate( $c['last_paid'], false ),
			);
		}
		wp_send_json_success( array( 'rows' => $out, 'total' => $total, 'pages' => (int) ceil( $total / $per ), 'page' => $page ) );
	}

	/* ------------------------------------------------------------------ statistics */

	/** Approved amounts per day / week (Saturday start) / Jalali month, plus key figures. */
	public static function stats() {
		global $wpdb;
		$t      = NP_Installer::tables();
		$tz     = wp_timezone();
		$offset = (int) $tz->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) );
		$since  = gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$daily = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(DATE_ADD(decided_at, INTERVAL %d SECOND)) AS d, SUM(amount_toman) AS amount, COUNT(*) AS cnt
				 FROM {$t['receipts']} WHERE status = 'approved' AND decided_at >= %s GROUP BY d",
				$offset,
				$since
			),
			ARRAY_A
		);
		$by_day = array();
		foreach ( $daily as $row ) {
			$by_day[ $row['d'] ] = array( (int) $row['amount'], (int) $row['cnt'] );
		}

		$today = new DateTime( 'now', $tz );
		$today->setTime( 0, 0 );
		$sum = static function ( DateTime $from, DateTime $to ) use ( $by_day ) {
			$a = 0;
			$c = 0;
			for ( $d = clone $from; $d <= $to; $d->modify( '+1 day' ) ) {
				$k = $d->format( 'Y-m-d' );
				if ( isset( $by_day[ $k ] ) ) {
					$a += $by_day[ $k ][0];
					$c += $by_day[ $k ][1];
				}
			}
			return array( $a, $c );
		};
		$jlabel = static function ( DateTime $d, $with_month = true ) {
			list( , $jm, $jd ) = NP_Format::gregorian_to_jalali( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), (int) $d->format( 'j' ) );
			return NP_Validator::to_persian_digits( $with_month ? sprintf( '%d/%d', $jm, $jd ) : (string) $jd );
		};
		$months = array( 1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' );

		// Daily: last 14 days.
		$days = array();
		for ( $i = 13; $i >= 0; $i-- ) {
			$d      = ( clone $today )->modify( "-$i day" );
			$s      = $sum( $d, $d );
			$days[] = array( 'label' => $jlabel( $d ), 'amount' => $s[0], 'count' => $s[1] );
		}
		// Weekly: last 12 weeks, Iranian week starts on Saturday.
		$dow        = (int) $today->format( 'w' ); // 0 = Sunday … 6 = Saturday.
		$week_start = ( clone $today )->modify( '-' . ( ( $dow + 1 ) % 7 ) . ' day' );
		$weeks      = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$from    = ( clone $week_start )->modify( '-' . ( 7 * $i ) . ' day' );
			$to      = ( clone $from )->modify( '+6 day' );
			$s       = $sum( $from, $to );
			$weeks[] = array( 'label' => $jlabel( $from ), 'amount' => $s[0], 'count' => $s[1] );
		}
		// Monthly: last 12 Jalali months.
		list( $jy, $jm ) = NP_Format::gregorian_to_jalali( (int) $today->format( 'Y' ), (int) $today->format( 'n' ), (int) $today->format( 'j' ) );
		$mlist = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$y = $jy;
			$m = $jm - $i;
			while ( $m < 1 ) {
				$m += 12;
				$y--;
			}
			list( $gy, $gm, $gd ) = NP_Format::jalali_to_gregorian( $y, $m, 1 );
			$from                 = new DateTime( sprintf( '%04d-%02d-%02d', $gy, $gm, $gd ), $tz );
			$ny                   = 12 === $m ? $y + 1 : $y;
			$nm                   = 12 === $m ? 1 : $m + 1;
			list( $gy, $gm, $gd ) = NP_Format::jalali_to_gregorian( $ny, $nm, 1 );
			$to                   = ( new DateTime( sprintf( '%04d-%02d-%02d', $gy, $gm, $gd ), $tz ) )->modify( '-1 day' );
			$s                    = $sum( $from, $to );
			$mlist[]              = array( 'label' => $months[ $m ], 'amount' => $s[0], 'count' => $s[1] );
		}

		$today_sum = $sum( $today, $today );
		$week_sum  = $sum( $week_start, $today );
		$month_sum = array( end( $mlist )['amount'], end( $mlist )['count'] );

		$agg = $wpdb->get_row(
			"SELECT SUM(status='approved') AS approved, SUM(status='rejected') AS rejected, SUM(status IN ('pending','needs_review','processing')) AS pending,
			        COALESCE(AVG(CASE WHEN status='approved' THEN amount_toman END),0) AS avg_amount,
			        COALESCE(AVG(CASE WHEN decided_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, submitted_at, decided_at) END),0) AS avg_minutes,
			        COALESCE(SUM(CASE WHEN status='approved' THEN amount_toman END),0) AS all_time,
			        COALESCE(SUM(account_created),0) AS new_accounts
			 FROM {$t['receipts']}",
			ARRAY_A
		);
		$top = $wpdb->get_results(
			"SELECT i.product_name AS name, COUNT(*) AS cnt, SUM(i.allocated_toman) AS revenue
			 FROM {$t['items']} i INNER JOIN {$t['receipts']} r ON r.id = i.receipt_id
			 WHERE r.status = 'approved' GROUP BY i.product_id ORDER BY cnt DESC LIMIT 5",
			ARRAY_A
		);
		// phpcs:enable

		$decided  = (int) $agg['approved'] + (int) $agg['rejected'];
		$minutes  = (int) round( (float) $agg['avg_minutes'] );
		$fa       = array( 'NP_Validator', 'to_persian_digits' );
		$duration = $minutes < 60 ? $fa( $minutes ) . ' دقیقه' : str_replace( '.', '٫', $fa( round( $minutes / 60, 1 ) ) ) . ' ساعت';

		return array(
			'cards'  => array(
				array( 'key' => 'today', 'label' => 'دریافتی امروز', 'value' => NP_Format::toman( $today_sum[0] ), 'sub' => $fa( $today_sum[1] ) . ' رسید تأییدشده' ),
				array( 'key' => 'week', 'label' => 'دریافتی این هفته', 'value' => NP_Format::toman( $week_sum[0] ), 'sub' => $fa( $week_sum[1] ) . ' رسید تأییدشده' ),
				array( 'key' => 'month', 'label' => 'دریافتی ماه ' . end( $mlist )['label'], 'value' => NP_Format::toman( $month_sum[0] ), 'sub' => $fa( $month_sum[1] ) . ' رسید تأییدشده' ),
				array( 'key' => 'all', 'label' => 'کل دریافتی تأییدشده', 'value' => NP_Format::toman( $agg['all_time'] ), 'sub' => $fa( (int) $agg['approved'] ) . ' رسید' ),
				array( 'key' => 'pending', 'label' => 'در انتظار بررسی', 'value' => $fa( (int) $agg['pending'] ), 'sub' => 'رسید' ),
				array( 'key' => 'rate', 'label' => 'نرخ تأیید', 'value' => $decided ? $fa( round( 100 * (int) $agg['approved'] / $decided ) ) . '٪' : '-', 'sub' => $fa( (int) $agg['rejected'] ) . ' رسید رد شده' ),
				array( 'key' => 'avg', 'label' => 'میانگین مبلغ پرداخت', 'value' => NP_Format::toman( round( (float) $agg['avg_amount'] ) ) ),
				array( 'key' => 'speed', 'label' => 'میانگین زمان بررسی', 'value' => $decided ? $duration : '-', 'sub' => $fa( (int) $agg['new_accounts'] ) . ' حساب کاربری جدید' ),
			),
			'daily'   => $days,
			'weekly'  => $weeks,
			'monthly' => $mlist,
			'top'     => array_map(
				static function ( $r ) {
					return array( 'name' => $r['name'], 'count' => (int) $r['cnt'], 'revenue' => NP_Format::toman( $r['revenue'] ) );
				},
				$top
			),
		);
	}

	public static function ajax_stats() {
		self::guard();
		wp_send_json_success( self::stats() );
	}

	/* ------------------------------------------------------------------ detail / actions */

	public static function ajax_get() {
		self::guard();
		$id  = absint( self::req( 'id' ) );
		$uid = sanitize_text_field( self::req( 'uid' ) );
		$r   = $id ? NP_Repository::get( $id ) : ( $uid ? NP_Repository::get_by_uid( $uid ) : null );
		if ( ! $r ) {
			wp_send_json_error( array( 'message' => 'رسید پیدا نشد.' ), 404 );
		}
		wp_send_json_success( self::detail( $r ) );
	}

	public static function detail( array $r ) {
		$id    = (int) $r['id'];
		$items = array();
		foreach ( NP_Repository::items( $id ) as $it ) {
			$current = null;
			if ( function_exists( 'wc_get_product' ) ) {
				$p       = wc_get_product( (int) $it['product_id'] );
				$current = $p && NP_Currency::is_configured() ? NP_Products::price_toman( $p ) : null;
			}
			$items[] = array(
				'product_id'    => (int) $it['product_id'],
				'name'          => $it['product_name'],
				'price'         => (int) $it['price_toman'],
				'price_now'     => $current,
				'allocated'     => (int) $it['allocated_toman'],
				'price_fmt'     => NP_Format::toman( $it['price_toman'] ),
				'allocated_fmt' => NP_Format::toman( $it['allocated_toman'] ),
				'discount_fmt'  => NP_Format::toman( (int) $it['price_toman'] > 0 ? max( 0, (int) $it['price_toman'] - (int) $it['allocated_toman'] ) : 0 ),
			);
		}

		$match_text = '';
		if ( in_array( $r['status'], NP_Review::EDITABLE_STATUSES, true ) ) {
			$m = NP_Accounts::match( $r );
			if ( 'existing' === $m['status'] ) {
				$u          = get_userdata( $m['user_id'] );
				$match_text = sprintf( 'حساب کاربری موجود پیدا شد: %s (شناسه %d). سفارش به همین حساب اضافه و رمز عبور آن به رمز جدید مشتری تغییر می‌کند.', $u ? $u->user_login : '', $m['user_id'] );
			} elseif ( 'conflict' === $m['status'] ) {
				$match_text = '⚠ ' . $m['message'];
			} else {
				$match_text = 'حساب کاربری جدید پس از تأیید ساخته می‌شود.';
			}
		}

		$audit = array();
		foreach ( NP_Repository::audit_for( $id ) as $a ) {
			$audit[] = array(
				'action' => $a['action'],
				'actor'  => $a['actor_id'] ? self::user_name( $a['actor_id'] ) : ( ! empty( $a['actor_label'] ) ? $a['actor_label'] : 'سیستم / مشتری' ),
				'date'   => NP_Format::jdate( $a['created_at'] ),
				'note'   => $a['note'],
				'before' => $a['before_data'] ? json_decode( $a['before_data'], true ) : null,
				'after'  => $a['after_data'] ? json_decode( $a['after_data'], true ) : null,
			);
		}
		$notes = array();
		foreach ( NP_Repository::notifications_for( $id ) as $n ) {
			$notes[] = array(
				'id'        => (int) $n['id'],
				'channel'   => $n['channel'],
				'event'     => $n['event'],
				'recipient' => $n['recipient'],
				'status'    => $n['status'],
				'message'   => (string) $n['error_message'],
				'msgid'     => (string) $n['provider_message_id'],
				'attempts'  => (int) $n['attempts'],
				'date'      => NP_Format::jdate( $n['updated_at'] ),
			);
		}

		return array_merge(
			self::card( $r, NP_Repository::items( $id ) ),
			array(
				'editable'        => in_array( $r['status'], NP_Review::EDITABLE_STATUSES, true ),
				'first_name'      => $r['first_name'],
				'last_name'       => $r['last_name'],
				'amount_raw'      => (int) $r['amount_toman'],
				'order_url'       => self::order_url( $r['order_id'] ),
				'reject_internal' => (string) $r['reject_reason_internal'],
				'reject_customer' => (string) $r['reject_reason_customer'],
				'image_deleted'   => $r['image_deleted_at'] ? NP_Format::jdate( $r['image_deleted_at'] ) : '',
				'items'           => $items,
				'match'           => $match_text,
				'audit'           => $audit,
				'notifications'   => $notes,
			)
		);
	}

	private static function order_url( $order_id ) {
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return '';
		}
		$order = wc_get_order( (int) $order_id );
		return $order ? $order->get_edit_order_url() : '';
	}

	public static function ajax_update() {
		self::guard();
		$id    = absint( self::req( 'id' ) );
		$alloc = self::req( 'allocations', null );
		$in    = array(
			'first_name'  => sanitize_text_field( self::req( 'first_name' ) ),
			'last_name'   => sanitize_text_field( self::req( 'last_name' ) ),
			'phone'       => sanitize_text_field( self::req( 'phone' ) ),
			'email'       => sanitize_text_field( self::req( 'email' ) ),
			'is_overseas' => self::req( 'is_overseas' ) ? 1 : 0,
			'amount'      => sanitize_text_field( self::req( 'amount' ) ),
		);
		if ( is_array( $alloc ) ) {
			$in['allocations'] = array_map( 'sanitize_text_field', $alloc );
		}
		$res = NP_Review::update( $id, $in );
		if ( is_wp_error( $res ) ) {
			$data = $res->get_error_data();
			wp_send_json_error(
				array(
					'message' => $res->get_error_message(),
					'fields'  => is_array( $data ) && isset( $data['fields'] ) ? $data['fields'] : array(),
				),
				422
			);
		}
		wp_send_json_success( array( 'receipt' => self::detail( NP_Repository::get( $id ) ), 'message' => 'تغییرات ذخیره شد.' ) );
	}

	public static function ajax_approve() {
		self::guard();
		$id  = absint( self::req( 'id' ) );
		$res = NP_Review::approve( $id );
		$r   = NP_Repository::get( $id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message(), 'receipt' => $r ? self::detail( $r ) : null ), 409 );
		}
		wp_send_json_success(
			array(
				'message' => ! empty( $res['already'] ) ? 'این رسید قبلاً تأیید شده بود؛ سفارش تکراری ساخته نشد.' : sprintf( 'رسید تأیید شد و سفارش شماره %s ساخته شد.', NP_Validator::to_persian_digits( $res['order_id'] ) ),
				'receipt' => self::detail( $r ),
			)
		);
	}

	public static function ajax_reject() {
		self::guard();
		$id  = absint( self::req( 'id' ) );
		$res = NP_Review::reject( $id, sanitize_textarea_field( self::req( 'internal' ) ), sanitize_textarea_field( self::req( 'customer' ) ) );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 409 );
		}
		wp_send_json_success( array( 'message' => 'رسید رد شد.', 'receipt' => self::detail( NP_Repository::get( $id ) ) ) );
	}

	public static function ajax_retry() {
		self::guard();
		$nid = absint( self::req( 'notification_id' ) );
		$n   = NP_Repository::get_notification( $nid );
		if ( ! $n || ! (int) $n['receipt_id'] ) {
			wp_send_json_error( array( 'message' => 'رکورد اعلان پیدا نشد.' ), 404 );
		}
		$res = NP_Notifier::retry( $nid );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 409 );
		}
		$r = NP_Repository::get( (int) $n['receipt_id'] );
		if ( empty( $res['success'] ) ) {
			wp_send_json_error( array( 'message' => 'ارسال مجدد ناموفق بود: ' . ( $res['message'] ?? '' ), 'receipt' => self::detail( $r ) ), 502 );
		}
		wp_send_json_success( array( 'message' => 'اعلان با موفقیت ارسال شد.', 'receipt' => self::detail( $r ) ) );
	}

	/** Stream (or download) a receipt image to an authorised reviewer. Never cached, never public. */
	public static function stream_image() {
		$token = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
		if ( ! NP_Portal_Gate::can_review() || ! NP_Portal_Gate::verify_csrf( $token ) ) {
			status_header( 403 );
			exit;
		}
		$r    = NP_Repository::get( absint( $_GET['id'] ?? 0 ) );
		$path = $r && $r['image_path'] ? NP_Storage::absolute_path( $r['image_path'] ) : '';
		if ( ! $path || ! is_readable( $path ) ) {
			status_header( 404 );
			exit;
		}
		$mime = 'image/webp' === $r['image_mime'] ? 'image/webp' : 'image/jpeg';
		$ext  = 'image/webp' === $mime ? 'webp' : 'jpg';
		$disp = ! empty( $_GET['download'] ) ? 'attachment' : 'inline';
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . $disp . '; filename="receipt-' . $r['receipt_uid'] . '.' . $ext . '"' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'" );
		header( 'Cache-Control: private, no-store, max-age=0' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}

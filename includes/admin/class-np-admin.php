<?php
/**
 * Administrator dashboard: Tools → Naghmeh Pardakht.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Admin {

	const PAGE  = 'naghmeh-pardakht';
	const NONCE = 'np_admin';

	public static function tabs() {
		return array(
			'dashboard'     => 'داشبورد',
			'transactions'  => 'تراکنش‌ها',
			'bank'          => 'حساب بانکی',
			'products'      => 'دوره‌ها',
			'sms'           => 'پیامک کاوه‌نگار',
			'telegram'      => 'تلگرام',
			'orders'        => 'سفارش و مشتری',
			'email'         => 'ایمیل',
			'portal'        => 'پنل بررسی',
			'general'       => 'فرم و نگهداری',
			'appearance'    => 'ظاهر و فونت',
			'notifications' => 'گزارش اعلان‌ها',
		);
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_np_save_settings', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_np_email_preview', array( __CLASS__, 'email_preview' ) );
		add_action( 'admin_post_np_hard_delete', array( __CLASS__, 'hard_delete' ) );
		foreach ( array( 'products', 'toggle_products', 'selected_products', 'save_courses', 'analytics', 'test_sms', 'test_telegram', 'run_cleanup', 'clear_logs', 'save_theme_fonts' ) as $a ) {
			add_action( 'wp_ajax_np_admin_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( NP_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ) );
	}

	/** Credit line in the admin footer, only on the plugin's own screen. */
	public static function footer_text( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'tools_page_' . self::PAGE === $screen->id ) {
			return 'نغمه‌پرداخت | طراحی شده توسط <a href="https://brklyn.ir" target="_blank" rel="noopener">بروکلین</a>';
		}
		return $text;
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">تنظیمات</a>' );
		return $links;
	}

	public static function menu() {
		add_management_page( 'نغمه‌پرداخت', 'نغمه‌پرداخت', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( 'tools_page_' . self::PAGE !== $hook ) {
			return;
		}
		if ( in_array( self::current_tab(), array( 'bank', 'products', 'appearance' ), true ) ) {
			wp_enqueue_media(); // Media library only on tabs with an image picker.
		}
		wp_enqueue_style( 'np-front', NP_URL . 'assets/css/np-front.css', array(), NP_Plugin::asset_ver( 'assets/css/np-front.css' ) );
		wp_enqueue_style( 'np-admin', NP_URL . 'assets/css/np-admin.css', array( 'np-front' ), NP_Plugin::asset_ver( 'assets/css/np-admin.css' ) );
		wp_add_inline_style( 'np-admin', NP_Plugin::inline_tokens() );
		wp_enqueue_script( 'np-admin', NP_URL . 'assets/js/np-admin.js', array(), NP_Plugin::asset_ver( 'assets/js/np-admin.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'np-admin',
			'NPAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'fontProbe' => array(
					'url'   => home_url( '/' ),
					'stale' => NP_Theme_Fonts::is_stale(),
				),
			)
		);
	}

	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'dashboard';
	}

	public static function tab_url( $tab ) {
		return admin_url( 'tools.php?page=' . self::PAGE . '&tab=' . $tab );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$tab      = self::current_tab();
		$s        = NP_Settings::all();
		$notices  = get_transient( 'np_admin_notice_' . get_current_user_id() );
		delete_transient( 'np_admin_notice_' . get_current_user_id() );
		include NP_DIR . 'templates/admin/page.php';
	}

	/** Shared POST handler for every settings tab. */
	public static function save() {
		$section = isset( $_POST['section'] ) ? sanitize_key( $_POST['section'] ) : '';
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		check_admin_referer( 'np_save_' . $section );
		list( $values, $errors ) = NP_Settings::sanitize_section( $section, $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized per field.
		if ( $values ) {
			NP_Settings::update( $values );
		}
		set_transient(
			'np_admin_notice_' . get_current_user_id(),
			array(
				'errors'  => $errors,
				'success' => $values ? 'تنظیمات ذخیره شد.' : '',
			),
			60
		);
		$tab = array_key_exists( $section, self::tabs() ) ? $section : 'dashboard';
		wp_safe_redirect( self::tab_url( $tab ) );
		exit;
	}

	/**
	 * Permanent deletion of one transaction. Requires all of: the «hard delete» setting,
	 * manage_options, a per-receipt nonce, the receipt ID typed again and the
	 * "cannot be undone" checkbox.
	 */
	public static function hard_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		$id = absint( $_POST['receipt_id'] ?? 0 );
		check_admin_referer( 'np_hard_delete_' . $id );
		$back   = wp_get_referer() ? wp_get_referer() : self::tab_url( 'transactions' );
		$notice = static function ( $errors, $success = '' ) use ( $back ) {
			set_transient( 'np_admin_notice_' . get_current_user_id(), array( 'errors' => $errors, 'success' => $success ), 60 );
			wp_safe_redirect( $back );
			exit;
		};
		if ( ! NP_Settings::get( 'hard_delete_enabled' ) ) {
			$notice( array( 'حذف دائمی غیرفعال است. ابتدا آن را در «فرم و نگهداری» فعال کنید.' ) );
		}
		$r     = NP_Repository::get( $id );
		$typed = strtoupper( trim( sanitize_text_field( wp_unslash( $_POST['confirm_uid'] ?? '' ) ) ) );
		if ( ! $r || $typed !== $r['receipt_uid'] || empty( $_POST['confirm_irreversible'] ) ) {
			$notice( array( 'برای حذف، شناسه رسید را دقیقاً وارد کنید و گزینه «این کار قابل بازگشت نیست» را تأیید کنید.' ) );
		}
		$res = NP_Repository::hard_delete( $id );
		if ( is_wp_error( $res ) ) {
			$notice( array( $res->get_error_message() ) );
		}
		$notice( array(), 'رسید ' . $r['receipt_uid'] . ' و همه داده‌های وابسته به آن برای همیشه حذف شد.' );
	}

	private static function guard() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی غیرمجاز یا نشست منقضی شده است.' ), 403 );
		}
	}

	public static function ajax_products() {
		self::guard();
		if ( ! function_exists( 'wc_get_products' ) ) {
			wp_send_json_error( array( 'message' => 'ووکامرس فعال نیست.' ) );
		}
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$filter = isset( $_POST['filter'] ) ? sanitize_key( $_POST['filter'] ) : 'all';
		$page   = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		wp_send_json_success( NP_Products::admin_search( $search, $filter, $page ) );
	}

	public static function ajax_toggle_products() {
		self::guard();
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$enable = ! empty( $_POST['enable'] );
		$cur    = NP_Settings::visible_products();
		foreach ( $ids as $id ) {
			if ( $enable ) {
				if ( NP_Products::is_eligible( wc_get_product( $id ) ) ) {
					$cur[] = $id;
				}
			} else {
				$cur = array_diff( $cur, array( $id ) );
			}
		}
		NP_Settings::update( array( 'visible_products' => array_values( array_unique( array_map( 'absint', $cur ) ) ) ) );
		wp_send_json_success( array( 'visible' => NP_Settings::visible_products() ) );
	}

	/** Render the approval email with sample data (admin only). */
	public static function email_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		check_admin_referer( 'np_email_preview' );
		$user = wp_get_current_user();
		$ctx  = array(
			'receipt'       => array(
				'receipt_uid'            => 'NPSAMPLE12',
				'amount_toman'           => 7500000,
				'submitted_at'           => NP_Format::now_utc(),
				'order_id'               => 0,
				'reject_reason_customer' => '',
			),
			'items'         => array(
				array( 'product_name' => 'دوره نمونه نقاشی رنگ روغن', 'allocated_toman' => 5000000 ),
				array( 'product_name' => 'دوره نمونه طراحی', 'allocated_toman' => 2500000 ),
			),
			'user'          => (object) array( 'user_login' => '09120000000', 'user_email' => $user->user_email ),
			'full_name'     => 'هنرجوی نمونه',
			'first_name'    => 'هنرجو',
			'last_name'     => 'نمونه',
			'phone'         => '09120000000',
			'email'         => $user->user_email,
			'username'      => '09120000000',
			'password'      => 'Sample12345678',
			'course_name'   => 'دوره نمونه نقاشی رنگ روغن',
			'course_names'  => 'دوره نمونه نقاشی رنگ روغن، دوره نمونه طراحی',
			'order_id'      => '1234',
			'amount_fmt'    => NP_Format::toman( 7500000 ),
			'receipt_uid'   => 'NPSAMPLE12',
			'site_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'login_url'     => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url(),
			'access_link'   => (string) NP_Settings::get( 'access_tutorial_url', '' ),
		);
		list( $subject, $html ) = NP_Notifier::email_content( $ctx, 'approved' );
		nocache_headers();
		echo NP_Mailer::layout( $subject, $html ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	public static function ajax_selected_products() {
		self::guard();
		wp_send_json_success( array( 'rows' => NP_Products::selected_for_admin() ) );
	}

	/** Save the display order of enabled products. */
	/**
	 * Save the whole «دوره‌ها» section at once: display order, every course's display
	 * name / image / price and the global «hide prices» switch. Validates everything first
	 * and writes once, so either all changes are stored or none.
	 */
	public static function ajax_save_courses() {
		self::guard();
		$raw  = isset( $_POST['data'] ) ? (string) wp_unslash( $_POST['data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- decoded and validated below.
		$data = strlen( $raw ) <= 500000 ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => 'داده دریافتی معتبر نیست.' ) );
		}
		list( $values, $bad ) = self::course_values( $data, NP_Settings::visible_products(), (array) NP_Settings::get( 'product_overrides', array() ) );
		if ( $bad ) {
			wp_send_json_error(
				array(
					'message' => 'قیمت نمایشی باید عدد صحیح (تومان) باشد یا خالی بماند. هیچ تغییری ذخیره نشد.',
					'rows'    => $bad,
				)
			);
		}
		NP_Settings::update( $values );
		wp_send_json_success( array( 'message' => 'همه تغییرات دوره‌ها ذخیره شد.' ) );
	}

	/**
	 * Validate a courses payload against the current state.
	 *
	 * @return array{0:array,1:int[]} settings values, ids with invalid prices
	 */
	public static function course_values( array $data, array $visible, array $overrides ) {
		$order   = array_map( 'absint', (array) ( $data['order'] ?? array() ) );
		$ordered = array_values( array_intersect( $order, $visible ) );
		$missing = array_values( array_diff( $visible, $ordered ) ); // Enabled meanwhile: keep, at the end.
		$bad     = array();
		foreach ( (array) ( $data['rows'] ?? array() ) as $id => $row ) {
			$id = absint( $id );
			if ( ! $id || ! in_array( $id, $visible, true ) || ! is_array( $row ) ) {
				continue;
			}
			$price = '';
			$rawp  = trim( (string) ( $row['price'] ?? '' ) );
			if ( '' !== $rawp ) {
				$v = NP_Validator::parse_amount( $rawp );
				if ( null === $v ) {
					$bad[] = $id;
					continue;
				}
				$price = (int) $v;
			}
			$image = absint( $row['image_id'] ?? 0 );
			if ( $image && ! wp_attachment_is_image( $image ) ) {
				$image = 0;
			}
			$overrides[ $id ] = array(
				'name'     => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
				'image_id' => $image,
				'price'    => $price,
			);
		}
		return array(
			array(
				'visible_products'  => array_merge( $ordered, $missing ),
				'product_overrides' => $overrides,
				'hide_prices'       => empty( $data['hide_prices'] ) ? 0 : 1,
			),
			$bad,
		);
	}

	/** Store the theme fonts detected by the browser on the plugin's admin screen. */
	public static function ajax_save_theme_fonts() {
		self::guard();
		$raw  = isset( $_POST['data'] ) ? (string) wp_unslash( $_POST['data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- decoded and rebuilt from validated parts in NP_Theme_Fonts.
		$data = strlen( $raw ) <= 200000 ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => 'داده دریافتی معتبر نیست.' ) );
		}
		$before = NP_Theme_Fonts::stored();
		$saved  = NP_Theme_Fonts::save_browser( $data );
		if ( '' === $saved['body'] ) {
			wp_send_json_error( array( 'message' => 'فونت قالب تشخیص داده نشد.' ) );
		}
		$msg = 'فونت متن: ' . NP_Theme_Fonts::primary( $saved['body'] ) . ' | فونت تیتر: ' . NP_Theme_Fonts::primary( $saved['heading'] ? $saved['heading'] : $saved['body'] );
		$msg .= ' | ' . count( $saved['faces'] ) . ' فایل فونت' . ( $saved['links'] ? ' + ' . count( $saved['links'] ) . ' فایل CSS فونت' : '' );
		wp_send_json_success(
			array(
				'message' => NP_Validator::to_persian_digits( $msg ),
				'changed' => ( $before['body'] ?? '' ) !== $saved['body'] || ( $before['heading'] ?? '' ) !== $saved['heading'],
			)
		);
	}

	public static function ajax_clear_logs() {
		self::guard();
		global $wpdb;
		$t = NP_Installer::tables();
		$n = (int) $wpdb->query( "DELETE FROM {$t['notifications']}" ); // phpcs:ignore
		wp_send_json_success( array( 'message' => sprintf( '%s رکورد گزارش حذف شد.', NP_Validator::to_persian_digits( $n ) ) ) );
	}

	/** Row count and on-disk size (data + index) of the notification log table. */
	public static function log_stats() {
		global $wpdb;
		$t    = NP_Installer::tables();
		$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['notifications']}" ); // phpcs:ignore
		$size = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(data_length + index_length, 0) FROM information_schema.TABLES WHERE table_schema = %s AND table_name = %s', DB_NAME, $t['notifications'] ) );
		$text = (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(COALESCE(error_message,'')) + LENGTH(recipient) + 200), 0) FROM {$t['notifications']}" ); // phpcs:ignore
		return array(
			'rows'      => $rows,
			'size'      => max( $size, $text ),
			'retention' => (int) NP_Settings::get( 'log_retention_days', 90 ),
		);
	}

	public static function ajax_analytics() {
		self::guard();
		$amount = static function ( $k ) {
			if ( ! isset( $_POST[ $k ] ) || '' === trim( (string) wp_unslash( $_POST[ $k ] ) ) ) { // phpcs:ignore
				return '';
			}
			$v = NP_Validator::parse_amount( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ); // phpcs:ignore
			return null === $v ? '' : $v;
		};
		$f = array(
			'status'      => isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : '',
			'date_from'   => NP_Format::parse_jalali_date( sanitize_text_field( wp_unslash( $_POST['date_from'] ?? '' ) ) ),
			'date_to'     => NP_Format::parse_jalali_date( sanitize_text_field( wp_unslash( $_POST['date_to'] ?? '' ) ) ),
			'product_id'  => absint( $_POST['product_id'] ?? 0 ),
			'reviewer_id' => absint( $_POST['reviewer_id'] ?? 0 ),
			'amount_min'  => $amount( 'amount_min' ),
			'amount_max'  => $amount( 'amount_max' ),
		);
		wp_send_json_success( NP_Analytics::report( $f ) );
	}

	public static function ajax_test_sms() {
		self::guard();
		$event = isset( $_POST['event'] ) && 'rejected' === $_POST['event'] ? 'rejected' : 'approved';
		$res   = NP_Notifier::test_sms( $event );
		if ( ! empty( $res['success'] ) ) {
			wp_send_json_success( array( 'message' => 'پیامک آزمایشی ارسال شد. شناسه پیام: ' . ( $res['message_id'] ?? '' ) ) );
		}
		wp_send_json_error( array( 'message' => 'ارسال ناموفق: ' . ( $res['message'] ?? '' ) . ( isset( $res['code'] ) ? ' (کد ' . $res['code'] . ')' : '' ) ) );
	}

	public static function ajax_test_telegram() {
		self::guard();
		$res = NP_Notifier::test_telegram();
		$res['success'] ? wp_send_json_success( array( 'message' => $res['message'] ) ) : wp_send_json_error( array( 'message' => $res['message'] ) );
	}

	public static function ajax_run_cleanup() {
		self::guard();
		$n = NP_Cron::run();
		wp_send_json_success( array( 'message' => sprintf( '%s تصویر قدیمی حذف شد.', NP_Validator::to_persian_digits( $n ) ) ) );
	}

	/** Recent notification records for the log tab. */
	public static function notification_log( $page = 1, $status = '' ) {
		global $wpdb;
		$t     = NP_Installer::tables();
		$where = '1 = %d';
		$args  = array( 1 );
		if ( in_array( $status, array( 'sent', 'failed', 'skipped' ), true ) ) {
			$where .= ' AND n.status = %s';
			$args[] = $status;
		}
		$args[] = 30;
		$args[] = max( 0, ( $page - 1 ) * 30 );
		return $wpdb->get_results( $wpdb->prepare( "SELECT n.*, r.receipt_uid FROM {$t['notifications']} n LEFT JOIN {$t['receipts']} r ON r.id = n.receipt_id WHERE $where ORDER BY n.id DESC LIMIT %d OFFSET %d", $args ), ARRAY_A ); // phpcs:ignore
	}

	/* ---------- small form helpers used by templates ---------- */

	public static function text( $name, $value, $attrs = '' ) {
		printf( '<input type="text" class="np-a-input" id="np-%1$s" name="%1$s" value="%2$s" %3$s>', esc_attr( $name ), esc_attr( $value ), $attrs ); // phpcs:ignore
	}

	public static function secret( $name, $is_set ) {
		printf(
			'<input type="password" class="np-a-input" id="np-%1$s" name="%1$s" value="" autocomplete="new-password" dir="ltr" placeholder="%2$s">',
			esc_attr( $name ),
			esc_attr( $is_set ? '•••••••• (ذخیره شده | برای تغییر مقدار جدید وارد کنید)' : 'وارد نشده' )
		);
		if ( $is_set ) {
			printf( '<label class="np-a-inline"><input type="checkbox" name="%s_clear" value="1"> حذف مقدار ذخیره‌شده</label>', esc_attr( $name ) );
		}
	}

	public static function checkbox( $name, $checked, $label ) {
		printf( '<label class="np-a-check"><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>', esc_attr( $name ), checked( (bool) $checked, true, false ), esc_html( $label ) );
	}

	public static function token_select( $map_key, $token, $current ) {
		echo '<select class="np-a-input" name="' . esc_attr( $map_key . '[' . $token . ']' ) . '">';
		foreach ( NP_Settings::token_sources() as $k => $label ) {
			if ( 'token' === $token && '' === $k ) {
				continue;
			}
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $current, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}
}

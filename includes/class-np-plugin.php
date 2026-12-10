<?php
/**
 * Main plugin wiring.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

final class NP_Plugin {

	/** @var NP_Plugin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		NP_Installer::maybe_upgrade();
		load_plugin_textdomain( 'naghmehr-pardakht', false, dirname( plugin_basename( NP_FILE ) ) . '/languages' );

		add_shortcode( 'naghmeh_pardakht_form', array( 'NP_Form', 'shortcode' ) );
		add_shortcode( 'naghmeh_pardakht_portal', array( 'NP_Portal', 'shortcode' ) );
		// Register on init: block themes render shortcodes before wp_enqueue_scripts fires,
		// and wp_localize_script() needs the handle to be registered already.
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_page_styles' ) );
		add_filter( 'print_styles_array', array( __CLASS__, 'attach_tokens' ) );

		// Public form endpoints (logged-in and logged-out visitors).
		foreach ( array( 'np_form_nonce', 'np_submit_receipt' ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( 'NP_Form', 'ajax_' . substr( $action, 3 ) ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( 'NP_Form', 'ajax_' . substr( $action, 3 ) ) );
		}
		// Reviewer endpoints. Registered for logged-out visitors too because the direct-link
		// gate has its own session; every handler requires NP_Portal_Gate auth + CSRF token.
		foreach ( array( 'queue', 'history', 'customers', 'stats', 'get', 'update', 'approve', 'reject', 'retry' ) as $a ) {
			add_action( 'wp_ajax_np_portal_' . $a, array( 'NP_Portal', 'ajax_' . $a ) );
			add_action( 'wp_ajax_nopriv_np_portal_' . $a, array( 'NP_Portal', 'ajax_' . $a ) );
		}
		add_action( 'wp_ajax_np_receipt_image', array( 'NP_Portal', 'stream_image' ) );
		add_action( 'wp_ajax_nopriv_np_receipt_image', array( 'NP_Portal', 'stream_image' ) );

		// Reviewer role: keep them out of wp-admin and route logins to the portal.
		add_action( 'admin_init', array( $this, 'restrict_reviewer_admin' ), 1 ); // Before WooCommerce's own My Account redirect.
		add_action( 'admin_init', array( 'NP_Installer', 'fix_autoload' ) );
		add_filter( 'show_admin_bar', array( $this, 'hide_admin_bar' ) );
		add_filter( 'login_redirect', array( $this, 'reviewer_login_redirect' ), 10, 3 );

		NP_Standalone::init();
		NP_Updater::init();
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		NP_Portal_Gate::init();
		NP_Reject_Link::init();
		// Flush once after a slug change/upgrade, after both rewrite rules are registered.
		add_action(
			'init',
			static function () {
				if ( get_option( 'np_flush_rewrite' ) ) {
					delete_option( 'np_flush_rewrite' );
					flush_rewrite_rules( false );
				}
			},
			99
		);
		NP_Fonts::init();
		// Invalidate the cached theme.json font lookup when Global Styles are edited.
		add_action(
			'save_post_wp_global_styles',
			static function () {
				update_option( 'np_gs_rev', time(), false );
			}
		);
		add_action( NP_Installer::CRON_HOOK, array( 'NP_Cron', 'run' ) );
		NP_Privacy::init();

		if ( is_admin() ) {
			NP_Admin::init();
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_wc_notice' ) );
		}
	}

	/** Credit line under the plugin description on the Plugins page. */
	public function row_meta( $meta, $file ) {
		if ( plugin_basename( NP_FILE ) === $file ) {
			$meta[] = sprintf(
				/* translators: %s: link to the author's site */
				esc_html__( 'طراحی شده با 🧡 توسط %s', 'naghmehr-pardakht' ),
				'<a href="https://brklyn.ir" target="_blank" rel="noopener noreferrer">' . esc_html__( 'بروکلین', 'naghmehr-pardakht' ) . '</a>'
			);
		}
		return $meta;
	}

	public function register_assets() {
		$footer = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);
		wp_register_style( 'np-front', NP_URL . 'assets/css/np-front.css', array(), self::asset_ver( 'assets/css/np-front.css' ) );
		wp_register_script( 'np-form', NP_URL . 'assets/js/np-form.js', array(), self::asset_ver( 'assets/js/np-form.js' ), $footer );
		wp_register_script( 'np-portal', NP_URL . 'assets/js/np-portal.js', array(), self::asset_ver( 'assets/js/np-portal.js' ), $footer );
	}

	/** Cache key for an asset: plugin version + file time, so edits reach browsers without a version bump. */
	public static function asset_ver( $rel ) {
		$t = @filemtime( NP_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return NP_VERSION . ( $t ? '.' . $t : '' );
	}

	/**
	 * Brand/font CSS is built only when np-front is actually printed (plugin pages), never on
	 * other requests: it reads settings and the theme's fonts.
	 */
	public static function attach_tokens( $todo ) {
		static $done = false;
		if ( ! $done && ! is_admin() && is_array( $todo ) && in_array( 'np-front', $todo, true ) ) { // Admin adds its own copy to np-admin.
			$done = true;
			wp_add_inline_style( 'np-front', self::inline_tokens() );
		}
		return $todo;
	}

	public function enqueue_page_styles() {
		// Enqueue CSS in <head> when the current page contains one of our shortcodes.
		$post = get_post();
		if ( $post && ( has_shortcode( $post->post_content, 'naghmeh_pardakht_form' ) || has_shortcode( $post->post_content, 'naghmeh_pardakht_portal' ) ) ) {
			wp_enqueue_style( 'np-front' );
		}
	}

	/**
	 * Brand color and fonts, appended to the plugin stylesheets.
	 *
	 * Fonts: the theme's fonts (detected) or the ones chosen in «ظاهر و فونت». When the
	 * theme font is unknown the rules are omitted so text simply inherits from the page.
	 */
	public static function inline_tokens() {
		$color   = sanitize_hex_color( NP_Settings::get( 'primary_color', '#630000' ) ) ?: '#630000';
		$body    = NP_Settings::font_css();
		$heading = NP_Settings::heading_font_css();
		$css     = NP_Theme_Fonts::import_css(); // @import must come first.
		$css    .= NP_Fonts::font_face_css() . NP_Theme_Fonts::face_css();
		$css    .= ':root{--np-primary:' . $color . ';';
		$css    .= 'inherit' !== $body ? '--np-font-body:' . $body . ';' : '';
		$css    .= 'inherit' !== $heading ? '--np-font-heading:' . $heading . ';' : '';
		$css    .= '}';
		if ( 'inherit' !== $body ) {
			$css .= 'body.np-standalone,.np-root,.np-root input,.np-root button,.np-root textarea,.np-root select,.np-root .np-a-input{font-family:var(--np-font-body);}';
		}
		if ( 'inherit' !== $heading ) {
			$css .= '.np-root h1,.np-root h2,.np-root h3,.np-root h4,.np-root .np-heading,.np-root .np-alloc__title{font-family:var(--np-font-heading);}';
		}
		return $css;
	}

	public static function is_reviewer_only( $user = null ) {
		$user = $user ? $user : wp_get_current_user();
		return $user && $user->exists() && $user->has_cap( NP_CAP_REVIEW ) && ! $user->has_cap( 'edit_posts' ) && ! $user->has_cap( 'manage_woocommerce' );
	}

	public function restrict_reviewer_admin() {
		if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}
		if ( self::is_reviewer_only() ) {
			wp_safe_redirect( NP_Settings::portal_url() );
			exit;
		}
	}

	public function hide_admin_bar( $show ) {
		return self::is_reviewer_only() ? false : $show;
	}

	public function reviewer_login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && self::is_reviewer_only( $user ) ) {
			return NP_Settings::portal_url();
		}
		return $redirect_to;
	}

	public function missing_wc_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>نغمه‌پرداخت:</strong> افزونه ووکامرس فعال نیست. فرم ثبت رسید و تأیید پرداخت‌ها تا فعال‌سازی ووکامرس غیرفعال می‌مانند.</p></div>';
	}
}

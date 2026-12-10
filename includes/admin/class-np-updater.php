<?php
/**
 * Updates from the plugin's own GitHub releases.
 *
 * - WordPress's native update system: the "Update URI" header points to GitHub, so
 *   WordPress asks this class (filter update_plugins_github.com) instead of wordpress.org.
 * - "Check for updates" on the Plugins page and in the settings (AJAX, nonce +
 *   update_plugins capability). Installing always goes through WordPress's Plugin_Upgrader.
 * - Only the latest published release is used (the API excludes drafts and pre-releases),
 *   only x.y.z tags are accepted, and the package must be a .zip asset of this repository,
 *   downloaded over HTTPS. No token is needed for a public repository.
 * - Results are cached for 6 hours (errors for 30 minutes) to respect GitHub's rate limit.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Updater {

	const REPO      = 'AmirhosseinBrooklyn/naghmehr-pardakht';
	const CACHE     = 'np_github_release';
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;
	const ERROR_TTL = 30 * MINUTE_IN_SECONDS;
	const NONCE     = 'np_check_update';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'native_update' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'guard_package' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'keep_folder_name' ), 10, 4 );
		add_filter( 'plugin_action_links_' . self::basename(), array( __CLASS__, 'action_link' ), 20 );
		add_action( 'wp_ajax_np_check_update', array( __CLASS__, 'ajax_check' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function basename() {
		return plugin_basename( NP_FILE );
	}

	public static function repo_url() {
		return 'https://github.com/' . self::REPO;
	}

	/* ------------------------------------------------------------ GitHub */

	/**
	 * Latest release, from cache unless $force.
	 *
	 * @return array|WP_Error {version, package, url, notes, published}
	 */
	public static function latest( $force = false ) {
		$cached = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return isset( $cached['error'] ) ? new WP_Error( 'np_update', $cached['error'] ) : $cached;
		}
		$res = self::fetch();
		set_site_transient( self::CACHE, is_wp_error( $res ) ? array( 'error' => $res->get_error_message() ) : $res, is_wp_error( $res ) ? self::ERROR_TTL : self::CACHE_TTL );
		return $res;
	}

	/** @return array|WP_Error */
	private static function fetch() {
		$response = wp_safe_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout'    => 10,
				'user-agent' => 'naghmehr-pardakht-updater',
				'headers'    => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'np_network', __( 'اتصال به گیت‌هاب برقرار نشد. اتصال اینترنت سرور را بررسی کنید و کمی بعد دوباره امتحان کنید.', 'naghmehr-pardakht' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code || ( 403 === $code && '0' === (string) wp_remote_retrieve_header( $response, 'x-ratelimit-remaining' ) ) ) {
			return new WP_Error( 'np_rate', __( 'سقف درخواست‌های گیت‌هاب برای این سرور فعلاً پر شده است. حدود یک ساعت دیگر دوباره بررسی کنید.', 'naghmehr-pardakht' ) );
		}
		if ( 404 === $code ) {
			return new WP_Error( 'np_none', __( 'هنوز نسخه‌ای در گیت‌هاب منتشر نشده است.', 'naghmehr-pardakht' ) );
		}
		if ( 200 !== $code ) {
			return new WP_Error( 'np_http', __( 'پاسخ گیت‌هاب قابل استفاده نبود. کمی بعد دوباره امتحان کنید.', 'naghmehr-pardakht' ) );
		}
		return self::parse( json_decode( (string) wp_remote_retrieve_body( $response ), true ) );
	}

	/**
	 * Validate a release object from the GitHub API.
	 *
	 * @return array|WP_Error
	 */
	public static function parse( $data ) {
		if ( ! is_array( $data ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return new WP_Error( 'np_none', __( 'نسخه پایدار تازه‌ای پیدا نشد.', 'naghmehr-pardakht' ) );
		}
		$version = ltrim( (string) ( $data['tag_name'] ?? '' ), 'vV' );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			return new WP_Error( 'np_tag', __( 'شماره نسخه آخرین انتشار معتبر نیست.', 'naghmehr-pardakht' ) );
		}
		$package = '';
		foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
			$url = is_array( $asset ) ? (string) ( $asset['browser_download_url'] ?? '' ) : '';
			if ( '.zip' === strtolower( substr( $url, -4 ) ) && self::is_own_package( $url ) ) {
				$package = $url;
				if ( 0 === strpos( basename( $url ), NP_SLUG ) ) {
					break; // Prefer the asset named after the plugin.
				}
			}
		}
		if ( '' === $package ) {
			return new WP_Error( 'np_asset', __( 'فایل ZIP افزونه به آخرین انتشار پیوست نشده است.', 'naghmehr-pardakht' ) );
		}
		$html_url = (string) ( $data['html_url'] ?? '' );
		return array(
			'version'   => $version,
			'package'   => $package,
			'url'       => 0 === strpos( $html_url, self::repo_url() . '/releases/' ) ? $html_url : self::repo_url() . '/releases',
			'notes'     => (string) ( $data['body'] ?? '' ),
			'published' => (string) ( $data['published_at'] ?? '' ),
		);
	}

	/** Only HTTPS release assets of this repository. */
	public static function is_own_package( $url ) {
		return 0 === strpos( (string) $url, self::repo_url() . '/releases/download/' ) && false === strpos( (string) $url, '..' );
	}

	public static function has_update( $release ) {
		return is_array( $release ) && version_compare( $release['version'], NP_VERSION, '>' );
	}

	/* ------------------------------------------------------------ WordPress updates */

	/** Filter update_plugins_github.com (WordPress 5.8+), used by wp_update_plugins(). */
	public static function native_update( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$release = self::latest();
		if ( is_wp_error( $release ) ) {
			return $update;
		}
		return self::update_item( $release );
	}

	private static function update_item( array $release ) {
		return array(
			'id'           => self::repo_url(),
			'slug'         => NP_SLUG,
			'plugin'       => self::basename(),
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires_php' => '7.4',
		);
	}

	/** Put the result into the update transient right away (used after a manual check). */
	private static function store_in_transient( array $release ) {
		$t = get_site_transient( 'update_plugins' );
		if ( ! is_object( $t ) ) {
			$t = new stdClass();
		}
		$item = (object) self::update_item( $release );
		unset( $t->response[ self::basename() ], $t->no_update[ self::basename() ] );
		if ( self::has_update( $release ) ) {
			$t->response[ self::basename() ] = $item;
		} else {
			$item->new_version = NP_VERSION;
			$t->no_update[ self::basename() ] = $item;
		}
		set_site_transient( 'update_plugins', $t );
	}

	/** "View details" popup. */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || NP_SLUG !== $args->slug ) {
			return $result;
		}
		$release = self::latest();
		if ( is_wp_error( $release ) ) {
			return $result;
		}
		return (object) array(
			'name'          => 'نغمه‌پرداخت (Naghmeh Pardakht)',
			'slug'          => NP_SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="https://brklyn.ir">بروکلین</a>',
			'homepage'      => self::repo_url(),
			'requires'      => '6.4',
			'requires_php'  => '7.4',
			'last_updated'  => $release['published'],
			'download_link' => $release['package'],
			'sections'      => array(
				'description' => esc_html__( 'ثبت رسید کارت‌به‌کارت، بررسی توسط واحد مالی و ساخت خودکار سفارش ووکامرس.', 'naghmehr-pardakht' ),
				'changelog'   => wpautop( esc_html( $release['notes'] ) ),
			),
		);
	}

	/** Refuse any package for this plugin that is not one of its own GitHub release assets. */
	public static function guard_package( $reply, $package, $upgrader, $hook_extra = array() ) {
		if ( isset( $hook_extra['plugin'] ) && self::basename() === $hook_extra['plugin'] && ! self::is_own_package( $package ) ) {
			return new WP_Error( 'np_package', __( 'آدرس فایل به‌روزرسانی معتبر نیست و دانلود انجام نشد.', 'naghmehr-pardakht' ) );
		}
		return $reply;
	}

	/** Keep the folder name "naghmehr-pardakht" whatever the ZIP's top folder is, so the plugin stays active. */
	public static function keep_folder_name( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( ! isset( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] || ! $wp_filesystem ) {
			return $source;
		}
		$wanted = trailingslashit( $remote_source ) . NP_SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) ) {
			return $source;
		}
		if ( ! $wp_filesystem->exists( trailingslashit( $source ) . 'naghmehr-pardakht.php' ) ) {
			return new WP_Error( 'np_package', __( 'فایل به‌روزرسانی ساختار درستی ندارد.', 'naghmehr-pardakht' ) );
		}
		return $wp_filesystem->move( $source, $wanted ) ? $wanted : new WP_Error( 'np_package', __( 'پوشه افزونه پس از به‌روزرسانی قابل تغییر نام نبود.', 'naghmehr-pardakht' ) );
	}

	/* ------------------------------------------------------------ UI */

	public static function update_url() {
		return wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( self::basename() ) ), 'upgrade-plugin_' . self::basename() );
	}

	public static function action_link( $links ) {
		if ( current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( NP_Admin::tab_url( 'general' ) . '#np-updates' ) . '" data-np-check-update>' . esc_html__( 'بررسی به‌روزرسانی', 'naghmehr-pardakht' ) . '</a>';
		}
		return $links;
	}

	public static function assets( $hook ) {
		if ( ! current_user_can( 'update_plugins' ) || ( 'plugins.php' !== $hook && 'tools_page_' . NP_Admin::PAGE !== $hook ) ) {
			return;
		}
		wp_enqueue_script( 'np-updater', NP_URL . 'assets/js/np-updater.js', array(), NP_Plugin::asset_ver( 'assets/js/np-updater.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'np-updater',
			'NPUpdater',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'checking' => __( 'در حال بررسی…', 'naghmehr-pardakht' ),
					'latest'   => __( 'افزونه به‌روز است.', 'naghmehr-pardakht' ),
					'newer'    => __( 'نسخه %s آماده نصب است.', 'naghmehr-pardakht' ),
					'update'   => __( 'به‌روزرسانی', 'naghmehr-pardakht' ),
					'notes'    => __( 'یادداشت‌های انتشار', 'naghmehr-pardakht' ),
					'failed'   => __( 'بررسی ناموفق بود. کمی بعد دوباره امتحان کنید.', 'naghmehr-pardakht' ),
				),
			)
		);
	}

	public static function ajax_check() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'نشست منقضی شده است. صفحه را تازه کنید و دوباره امتحان کنید.', 'naghmehr-pardakht' ) ), 403 );
		}
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error( array( 'message' => __( 'شما اجازه به‌روزرسانی افزونه‌ها را ندارید.', 'naghmehr-pardakht' ) ), 403 );
		}
		// A manual check skips the cache, but not more than once every 30 seconds.
		$force = ! get_transient( 'np_update_checked_recently' );
		set_transient( 'np_update_checked_recently', 1, 30 );
		$release = self::latest( $force );
		if ( is_wp_error( $release ) ) {
			wp_send_json_error( array( 'message' => $release->get_error_message() ) );
		}
		self::store_in_transient( $release );
		wp_send_json_success(
			array(
				'installed' => NP_VERSION,
				'latest'    => $release['version'],
				'update'    => self::has_update( $release ),
				'notesUrl'  => esc_url_raw( $release['url'] ),
				'updateUrl' => self::has_update( $release ) ? esc_url_raw( wp_specialchars_decode( self::update_url() ) ) : '', // wp_nonce_url() returns HTML-escaped (&amp;); JSON needs plain &.
			)
		);
	}
}

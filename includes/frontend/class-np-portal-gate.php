<?php
/**
 * Reviewer portal direct link (e.g. https://example.com/review-panel/) protected by a
 * username/password configured in the plugin settings.
 *
 * Access is granted to:
 *  - a session opened through the gate login (username + password from settings), or
 *  - a logged-in WordPress user with the np_review_receipts capability.
 *
 * Security:
 *  - The password is stored only as a WordPress hash (wp_hash_password).
 *  - Sessions are random 256-bit tokens kept server-side (transients, keyed by SHA-256
 *    of the token) and sent as an HttpOnly, SameSite=Strict cookie (Secure on HTTPS).
 *  - Changing the credentials bumps a generation counter that invalidates all sessions.
 *  - Login attempts are rate limited per IP (5 / 15 min) and per username (20 / hour).
 *  - Every AJAX call needs a CSRF token bound to the session (HMAC) or a WP nonce.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Portal_Gate {

	const QUERY_VAR = 'np_review_panel';
	const COOKIE    = 'np_portal_session';
	const NONCE     = 'np_portal';

	/** @var array|null|false */
	private static $current = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	public static function slug() {
		$slug = sanitize_title( (string) NP_Settings::get( 'portal_slug', 'review-panel' ) );
		return '' !== $slug ? $slug : 'review-panel';
	}

	public static function add_rewrite() {
		add_rewrite_rule( '^' . preg_quote( self::slug(), '/' ) . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function url() {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( user_trailingslashit( self::slug() ) );
		}
		return add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
	}

	public static function is_configured() {
		return '' !== (string) NP_Settings::get( 'portal_username', '' ) && '' !== (string) NP_Settings::get( 'portal_password_hash', '' );
	}

	/* ------------------------------------------------------------------ identity */

	/**
	 * Who is reviewing right now.
	 *
	 * @return array{type:string,id:int,label:string}|null
	 */
	public static function current() {
		if ( false !== self::$current ) {
			return self::$current;
		}
		self::$current = null;
		if ( is_user_logged_in() && current_user_can( NP_CAP_REVIEW ) ) {
			$u             = wp_get_current_user();
			self::$current = array(
				'type'  => 'wp',
				'id'    => (int) $u->ID,
				'label' => $u->display_name,
			);
			return self::$current;
		}
		$session = self::session();
		if ( $session ) {
			self::$current = array(
				'type'  => 'gate',
				'id'    => 0,
				'label' => 'پنل مستقیم (' . $session['user'] . ')',
			);
		}
		return self::$current;
	}

	public static function reset() {
		self::$current = false;
	}

	public static function can_review() {
		return null !== self::current();
	}

	public static function actor_id() {
		$c = self::current();
		return $c ? (int) $c['id'] : get_current_user_id();
	}

	public static function actor_label() {
		$c = self::current();
		return $c ? substr( (string) $c['label'], 0, 100 ) : '';
	}

	/* ------------------------------------------------------------------ sessions */

	private static function token_from_cookie() {
		$t = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return preg_match( '/^[a-f0-9]{64}$/', $t ) ? $t : '';
	}

	private static function session_key( $token ) {
		return 'np_ps_' . substr( hash( 'sha256', $token ), 0, 40 );
	}

	/** @return array|null */
	private static function session() {
		$token = self::token_from_cookie();
		if ( ! $token || ! self::is_configured() ) {
			return null;
		}
		$data = get_transient( self::session_key( $token ) );
		if ( ! is_array( $data ) || (int) $data['gen'] !== (int) NP_Settings::get( 'portal_session_gen', 1 ) || $data['user'] !== NP_Settings::get( 'portal_username' ) ) {
			return null;
		}
		return $data;
	}

	private static function set_cookie( $value, $expires ) {
		$_COOKIE[ self::COOKIE ] = $value;
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);
	}

	/**
	 * Check credentials and open a session.
	 *
	 * @return true|string error message
	 */
	public static function login( $username, $password ) {
		$ip = NP_Rate_Limiter::ip_hash();
		if ( ! NP_Rate_Limiter::hit( 'gate_login|' . $ip, 5, 15 * MINUTE_IN_SECONDS ) ) {
			return 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۵ دقیقه دیگر دوباره تلاش کنید.';
		}
		if ( ! self::is_configured() ) {
			return 'ورود با نام کاربری و رمز پنل هنوز در تنظیمات افزونه فعال نشده است.';
		}
		$cfg_user = (string) NP_Settings::get( 'portal_username' );
		if ( ! NP_Rate_Limiter::hit( 'gate_login_user|' . strtolower( $cfg_user ), 20, HOUR_IN_SECONDS ) ) {
			return 'ورود به این پنل موقتاً به دلیل تلاش‌های مکرر مسدود شده است. یک ساعت دیگر تلاش کنید.';
		}
		$user_ok = hash_equals( strtolower( $cfg_user ), strtolower( (string) $username ) );
		$pass_ok = wp_check_password( (string) $password, (string) NP_Settings::get( 'portal_password_hash' ) );
		if ( ! $user_ok || ! $pass_ok ) {
			usleep( 400000 ); // Slow down online guessing a little.
			return 'نام کاربری یا رمز عبور نادرست است.';
		}
		$token = bin2hex( random_bytes( 32 ) );
		$hours = (int) NP_Settings::get( 'portal_session_hours', 12 );
		set_transient(
			self::session_key( $token ),
			array(
				'user' => $cfg_user,
				'gen'  => (int) NP_Settings::get( 'portal_session_gen', 1 ),
				'ip'   => $ip,
			),
			$hours * HOUR_IN_SECONDS
		);
		self::set_cookie( $token, time() + $hours * HOUR_IN_SECONDS );
		self::reset();
		return true;
	}

	public static function logout() {
		$token = self::token_from_cookie();
		if ( $token ) {
			delete_transient( self::session_key( $token ) );
		}
		self::set_cookie( '', time() - YEAR_IN_SECONDS );
		unset( $_COOKIE[ self::COOKIE ] );
		self::reset();
	}

	/* ------------------------------------------------------------------ CSRF */

	public static function csrf_token() {
		$c = self::current();
		if ( ! $c ) {
			return '';
		}
		if ( 'wp' === $c['type'] ) {
			return wp_create_nonce( self::NONCE );
		}
		return hash_hmac( 'sha256', 'np-csrf|' . self::token_from_cookie(), wp_salt( 'nonce' ) );
	}

	public static function verify_csrf( $token ) {
		$c = self::current();
		if ( ! $c || ! is_string( $token ) || '' === $token ) {
			return false;
		}
		if ( 'wp' === $c['type'] ) {
			return (bool) wp_verify_nonce( $token, self::NONCE );
		}
		return hash_equals( hash_hmac( 'sha256', 'np-csrf|' . self::token_from_cookie(), wp_salt( 'nonce' ) ), $token );
	}

	public static function logout_url() {
		$c = self::current();
		if ( $c && 'wp' === $c['type'] ) {
			return wp_logout_url( self::url() );
		}
		return add_query_arg( array( 'np_gate_logout' => 1, '_np' => self::csrf_token() ), self::url() );
	}

	/* ------------------------------------------------------------------ page */

	public static function maybe_render() {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: same-origin', true );
		header( 'X-Frame-Options: DENY', true );
		add_filter( 'show_admin_bar', '__return_false', 99 );

		if ( ! NP_Rate_Limiter::hit( 'gate_page|' . NP_Rate_Limiter::ip_hash(), 120, MINUTE_IN_SECONDS ) ) {
			status_header( 429 );
			echo 'Too many requests';
			exit;
		}
		$error = '';
		// phpcs:disable WordPress.Security.NonceVerification -- login form checked below with a nonce.
		if ( isset( $_GET['np_gate_logout'] ) ) {
			if ( self::verify_csrf( sanitize_text_field( wp_unslash( $_GET['_np'] ?? '' ) ) ) ) {
				self::logout();
			}
			wp_safe_redirect( self::url() );
			exit;
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['np_gate_user'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_np_gate'] ?? '' ) ), 'np_gate_login' ) ) {
				$error = 'نشست صفحه منقضی شده است. لطفاً دوباره تلاش کنید.';
			} else {
				$res = self::login( sanitize_user( wp_unslash( $_POST['np_gate_user'] ), true ), (string) wp_unslash( $_POST['np_gate_pass'] ?? '' ) );
				if ( true === $res ) {
					$receipt = isset( $_GET['receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['receipt'] ) ) : '';
					wp_safe_redirect( $receipt ? add_query_arg( 'receipt', rawurlencode( $receipt ), self::url() ) : self::url() );
					exit;
				}
				$error = $res;
			}
		}
		// phpcs:enable

		$can = self::can_review();
		status_header( $can ? 200 : 200 );
		include NP_DIR . 'templates/standalone-portal.php';
		exit;
	}
}

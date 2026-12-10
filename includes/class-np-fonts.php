<?php
/**
 * Uploaded font files (WOFF2/WOFF/TTF/OTF) for the plugin's own interfaces.
 *
 * The @font-face rules are attached as inline CSS to the plugin's stylesheets, so the
 * font files are requested only on pages that render a plugin interface (customer link,
 * reviewer portal, shortcode pages and the plugin's admin screen) | never elsewhere.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Fonts {

	const MAX_BYTES = 5242880; // 5 MB.
	const FORMATS   = array(
		'woff2' => 'woff2',
		'woff'  => 'woff',
		'ttf'   => 'truetype',
		'otf'   => 'opentype',
	);

	public static function init() {
		add_action( 'admin_post_np_font_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_np_font_delete', array( __CLASS__, 'handle_delete' ) );
	}

	public static function dir() {
		$u = wp_upload_dir( null, false );
		return trailingslashit( $u['basedir'] ) . 'np-fonts/';
	}

	public static function url() {
		$u = wp_upload_dir( null, false );
		return trailingslashit( $u['baseurl'] ) . 'np-fonts/';
	}

	/** @return array[] */
	public static function all() {
		return array_values( array_filter( (array) NP_Settings::get( 'uploaded_fonts', array() ), 'is_array' ) );
	}

	public static function families() {
		return array_values( array_unique( array_map( static function ( $f ) { return (string) $f['family']; }, self::all() ) ) );
	}

	public static function sanitize_family( $name ) {
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^A-Za-z0-9 \-_]/', '', (string) $name ) ) );
	}

	/** Validate the binary signature of a font file. */
	public static function signature_ok( $path, $ext ) {
		$head = (string) file_get_contents( $path, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		switch ( $ext ) {
			case 'woff2':
				return 'wOF2' === $head;
			case 'woff':
				return 'wOFF' === $head;
			case 'ttf':
				return "\x00\x01\x00\x00" === $head || 'true' === $head;
			case 'otf':
				return 'OTTO' === $head || "\x00\x01\x00\x00" === $head;
		}
		return false;
	}

	/**
	 * Store an uploaded font.
	 *
	 * @return true|string error
	 */
	public static function store( array $file, $family, $weight, $style ) {
		$family = self::sanitize_family( $family );
		if ( '' === $family ) {
			return 'نام خانواده فونت را با حروف انگلیسی وارد کنید (مثلاً YekanBakh).';
		}
		if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return 'فایل فونت دریافت نشد.';
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) && ! apply_filters( 'np_allow_non_uploaded_file', false, $file['tmp_name'] ) ) {
			return 'فایل فونت معتبر نیست.';
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( ! isset( self::FORMATS[ $ext ] ) ) {
			return 'فقط فایل‌های WOFF2، WOFF، TTF و OTF پذیرفته می‌شوند.';
		}
		if ( filesize( $file['tmp_name'] ) > self::MAX_BYTES ) {
			return 'حجم فایل فونت نباید بیشتر از ۵ مگابایت باشد.';
		}
		if ( ! self::signature_ok( $file['tmp_name'], $ext ) ) {
			return 'محتوای فایل با فرمت فونت اعلام‌شده مطابقت ندارد.';
		}
		$weight = (int) $weight;
		$weight = in_array( $weight, array( 100, 200, 300, 400, 500, 600, 700, 800, 900 ), true ) ? $weight : 400;
		$style  = 'italic' === $style ? 'italic' : 'normal';

		wp_mkdir_p( self::dir() );
		if ( ! file_exists( self::dir() . 'index.php' ) ) {
			file_put_contents( self::dir() . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		$name = sanitize_file_name( strtolower( $family ) ) . '-' . $weight . '-' . substr( bin2hex( random_bytes( 4 ) ), 0, 8 ) . '.' . $ext;
		$dest = self::dir() . $name;
		$ok   = is_uploaded_file( $file['tmp_name'] ) ? move_uploaded_file( $file['tmp_name'], $dest ) : copy( $file['tmp_name'], $dest );
		if ( ! $ok ) {
			return 'ذخیره فایل فونت ممکن نشد.';
		}
		$fonts   = self::all();
		$fonts[] = array(
			'family' => $family,
			'file'   => $name,
			'format' => $ext,
			'weight' => $weight,
			'style'  => $style,
		);
		NP_Settings::update( array( 'uploaded_fonts' => $fonts ) );
		return true;
	}

	public static function delete( $file ) {
		$fonts = self::all();
		$keep  = array();
		foreach ( $fonts as $f ) {
			if ( $f['file'] === $file ) {
				$path = self::dir() . basename( $f['file'] );
				if ( file_exists( $path ) ) {
					wp_delete_file( $path );
				}
				continue;
			}
			$keep[] = $f;
		}
		NP_Settings::update( array( 'uploaded_fonts' => $keep ) );
	}

	/** @font-face rules for every uploaded font. */
	public static function font_face_css() {
		$css = '';
		foreach ( self::all() as $f ) {
			if ( ! isset( self::FORMATS[ $f['format'] ] ) ) {
				continue;
			}
			$css .= sprintf(
				"@font-face{font-family:'%s';src:url('%s') format('%s');font-weight:%d;font-style:%s;font-display:swap;}",
				self::sanitize_family( $f['family'] ),
				esc_url_raw( self::url() . rawurlencode( basename( $f['file'] ) ) ),
				self::FORMATS[ $f['format'] ],
				(int) $f['weight'],
				'italic' === $f['style'] ? 'italic' : 'normal'
			);
		}
		return $css;
	}

	public static function handle_upload() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		check_admin_referer( 'np_font_upload' );
		$res = isset( $_FILES['font_file'] ) ? self::store( $_FILES['font_file'], wp_unslash( $_POST['font_family_name'] ?? '' ), absint( $_POST['font_weight'] ?? 400 ), sanitize_key( $_POST['font_style'] ?? 'normal' ) ) : 'فایلی انتخاب نشده است.'; // phpcs:ignore
		set_transient( 'np_admin_notice_' . get_current_user_id(), array( 'errors' => true === $res ? array() : array( $res ), 'success' => true === $res ? 'فونت بارگذاری شد. اکنون می‌توانید آن را برای تیترها یا متن انتخاب کنید.' : '' ), 60 );
		wp_safe_redirect( NP_Admin::tab_url( 'appearance' ) );
		exit;
	}

	public static function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز', 403 );
		}
		check_admin_referer( 'np_font_delete' );
		self::delete( sanitize_file_name( wp_unslash( $_POST['font_file'] ?? '' ) ) );
		set_transient( 'np_admin_notice_' . get_current_user_id(), array( 'errors' => array(), 'success' => 'فونت حذف شد.' ), 60 );
		wp_safe_redirect( NP_Admin::tab_url( 'appearance' ) );
		exit;
	}
}

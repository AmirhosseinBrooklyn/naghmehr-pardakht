<?php
/**
 * Protected receipt image storage, validation and re-encoding.
 *
 * Images live in a randomly named directory under uploads (or a custom path via the
 * NP_RECEIPTS_DIR constant, ideally outside the web root). The directory is protected
 * with .htaccess / web.config / index.php; filenames are 32 random hex chars; images are
 * only ever served by NP_Portal::stream_image() after a capability check.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Storage {

	const ALLOWED_MIME = array( 'image/jpeg', 'image/png', 'image/webp' );
	const MAX_PIXELS   = 40000000; // Decompression-bomb guard (40 MP).
	const MAX_EDGE     = 2400;     // Longest edge after optimisation.

	/**
	 * Storage directory, in order of preference:
	 *  1. NP_RECEIPTS_DIR constant (wp-config.php).
	 *  2. A directory chosen once and remembered in 'np_storage_path': outside the web
	 *     document root when that can be verified (works on Nginx, where .htaccess is ignored).
	 *  3. A randomly named, .htaccess-protected directory under uploads (fallback).
	 */
	public static function base_dir() {
		if ( defined( 'NP_RECEIPTS_DIR' ) && NP_RECEIPTS_DIR ) {
			return trailingslashit( NP_RECEIPTS_DIR );
		}
		$path = get_option( 'np_storage_path' );
		if ( $path ) {
			return trailingslashit( $path );
		}
		$dirname = get_option( 'np_storage_dirname' );
		if ( ! $dirname ) {
			$dirname = 'np-receipts-' . bin2hex( random_bytes( 12 ) );
			update_option( 'np_storage_dirname', $dirname, false );
		}
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . $dirname . '/';
	}

	/**
	 * Called on activation (a web request, so DOCUMENT_ROOT is known): if the folder that
	 * contains the WordPress install is writable and NOT inside the web document root,
	 * store receipts there so the web server can never serve them directly.
	 * Never moves an existing store.
	 */
	public static function choose_location() {
		if ( ( defined( 'NP_RECEIPTS_DIR' ) && NP_RECEIPTS_DIR ) || get_option( 'np_storage_path' ) || get_option( 'np_storage_dirname' ) ) {
			return;
		}
		$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : false;
		$parent  = realpath( dirname( untrailingslashit( ABSPATH ) ) );
		if ( ! $docroot || ! $parent || '/' === $parent || ! wp_is_writable( $parent ) ) {
			return;
		}
		if ( 0 === strpos( trailingslashit( $parent ), trailingslashit( $docroot ) ) ) {
			return; // Parent is inside the public web root: not safe.
		}
		$dir = trailingslashit( $parent ) . 'np-private-receipts-' . bin2hex( random_bytes( 8 ) );
		if ( wp_mkdir_p( $dir ) ) {
			update_option( 'np_storage_path', $dir, false );
		}
	}

	/** True when storage is known to be outside the public web root. */
	public static function is_outside_webroot() {
		$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : false;
		$dir     = realpath( self::base_dir() );
		if ( ! $docroot || ! $dir ) {
			return null;
		}
		return 0 !== strpos( trailingslashit( $dir ), trailingslashit( $docroot ) );
	}

	public static function ensure_protected_dir() {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$files = array(
			'.htaccess'  => "# Naghmeh Pardakht: receipts are private.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\nOptions -Indexes\n",
			'web.config' => '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
			'index.php'  => "<?php\n// Silence is golden.\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		return is_dir( $dir ) && is_writable( $dir );
	}

	/**
	 * Validate an uploaded file array ($_FILES entry) and store a re-encoded copy.
	 *
	 * @return array|WP_Error { path (relative), mime, bytes }
	 */
	public static function store_upload( $file ) {
		$max_bytes = (int) NP_Settings::get( 'max_upload_mb', 10 ) * 1024 * 1024;

		if ( empty( $file ) || ! is_array( $file ) || ! isset( $file['error'] ) ) {
			return new WP_Error( 'np_no_file', 'لطفاً تصویر رسید پرداخت را بارگذاری کنید.' );
		}
		if ( UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] ) {
			return new WP_Error( 'np_too_large', sprintf( 'حجم فایل بیش از حد مجاز (%s مگابایت) است.', NP_Validator::to_persian_digits( (int) NP_Settings::get( 'max_upload_mb', 10 ) ) ) );
		}
		if ( UPLOAD_ERR_NO_FILE === $file['error'] ) {
			return new WP_Error( 'np_no_file', 'لطفاً تصویر رسید پرداخت را بارگذاری کنید.' );
		}
		if ( UPLOAD_ERR_OK !== $file['error'] || empty( $file['tmp_name'] ) ) {
			return new WP_Error( 'np_upload_error', 'بارگذاری فایل با خطا مواجه شد. لطفاً دوباره تلاش کنید.' );
		}
		$tmp = $file['tmp_name'];
		// Only accept genuine HTTP uploads (allow tests to bypass through a filter on CLI).
		if ( ! is_uploaded_file( $tmp ) && ! apply_filters( 'np_allow_non_uploaded_file', false, $tmp ) ) {
			return new WP_Error( 'np_upload_error', 'فایل بارگذاری‌شده معتبر نیست.' );
		}
		$size = filesize( $tmp );
		if ( false === $size || $size <= 0 ) {
			return new WP_Error( 'np_corrupt', 'فایل تصویر خالی یا خراب است.' );
		}
		if ( $size > $max_bytes ) {
			return new WP_Error( 'np_too_large', sprintf( 'حجم فایل بیش از حد مجاز (%s مگابایت) است.', NP_Validator::to_persian_digits( (int) NP_Settings::get( 'max_upload_mb', 10 ) ) ) );
		}

		// Inspect real content: magic bytes via finfo, then a full image parse.
		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = (string) finfo_file( $finfo, $tmp );
			finfo_close( $finfo );
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info || empty( $info['mime'] ) ) {
			return new WP_Error( 'np_bad_type', 'فایل انتخاب‌شده تصویر معتبری نیست. فقط تصاویر JPG، PNG و WebP پذیرفته می‌شوند.' );
		}
		if ( ! in_array( $info['mime'], self::ALLOWED_MIME, true ) || ( $mime && ! in_array( $mime, self::ALLOWED_MIME, true ) ) || ( $mime && $mime !== $info['mime'] ) ) {
			return new WP_Error( 'np_bad_type', 'فرمت فایل پشتیبانی نمی‌شود. فقط تصاویر JPG، PNG و WebP پذیرفته می‌شوند.' );
		}
		$w = (int) $info[0];
		$h = (int) $info[1];
		if ( $w < 50 || $h < 50 || ( $w * $h ) > self::MAX_PIXELS ) {
			return new WP_Error( 'np_bad_dimensions', 'ابعاد تصویر برای بررسی رسید مناسب نیست.' );
		}

		if ( ! self::ensure_protected_dir() ) {
			return new WP_Error( 'np_storage', 'امکان ذخیره‌سازی امن تصویر وجود ندارد. لطفاً با پشتیبانی تماس بگیرید.' );
		}

		$stored = self::reencode( $tmp, $info['mime'], $w, $h );
		if ( is_array( $stored ) ) {
			$stored['orig_bytes'] = (int) $size; // For the "storage saved" statistics.
		}
		return $stored;
	}

	/** Best available output format: WebP via GD, WebP via Imagick, else optimised JPEG. */
	public static function output_engine() {
		if ( function_exists( 'imagewebp' ) && ( ! function_exists( 'gd_info' ) || ! empty( gd_info()['WebP Support'] ) ) ) {
			return 'gd-webp';
		}
		if ( class_exists( 'Imagick' ) ) {
			try {
				if ( Imagick::queryFormats( 'WEBP' ) ) {
					return 'imagick-webp';
				}
			} catch ( Exception $e ) {
				unset( $e );
			}
		}
		return function_exists( 'imagejpeg' ) ? 'gd-jpeg' : 'wp-editor';
	}

	/**
	 * Decode and re-encode the image (strips metadata and any appended payload),
	 * downscale large images and prefer WebP output.
	 */
	private static function reencode( $tmp, $mime, $w, $h ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return self::reencode_with_wp_editor( $tmp );
		}
		$raw = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$img = @imagecreatefromstring( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		unset( $raw );
		if ( ! $img ) {
			return new WP_Error( 'np_corrupt', 'فایل تصویر خراب است یا قابل خواندن نیست.' );
		}

		// Respect EXIF orientation for JPEG photos taken by phones.
		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$exif = @exif_read_data( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$rot  = array( 3 => 180, 6 => -90, 8 => 90 );
			if ( ! empty( $exif['Orientation'] ) && isset( $rot[ $exif['Orientation'] ] ) ) {
				$rotated = imagerotate( $img, $rot[ $exif['Orientation'] ], 0 );
				if ( $rotated ) {
					imagedestroy( $img );
					$img = $rotated;
					$w   = imagesx( $img );
					$h   = imagesy( $img );
				}
			}
		}

		$scale = min( 1, self::MAX_EDGE / max( $w, $h ) );
		$nw    = max( 1, (int) round( $w * $scale ) );
		$nh    = max( 1, (int) round( $h * $scale ) );
		$out   = imagecreatetruecolor( $nw, $nh );
		$white = imagecolorallocate( $out, 255, 255, 255 );
		imagefill( $out, 0, 0, $white ); // Flatten transparency onto white for legibility.
		imagecopyresampled( $out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h );
		imagedestroy( $img );

		$name   = bin2hex( random_bytes( 16 ) );
		$dir    = self::base_dir();
		$engine = self::output_engine();
		$ok     = false;
		if ( 'gd-webp' === $engine ) {
			$rel      = $name . '.webp';
			$ok       = imagewebp( $out, $dir . $rel, 80 );
			$out_mime = 'image/webp';
		} elseif ( 'imagick-webp' === $engine ) {
			// GD without WebP: hand the cleaned bitmap to Imagick for WebP encoding.
			$rel      = $name . '.webp';
			$out_mime = 'image/webp';
			try {
				ob_start();
				imagepng( $out, null, 1 );
				$png = (string) ob_get_clean();
				$im  = new Imagick();
				$im->readImageBlob( $png );
				$im->stripImage();
				$im->setImageFormat( 'webp' );
				$im->setImageCompressionQuality( 80 );
				$ok = $im->writeImage( $dir . $rel );
				$im->clear();
			} catch ( Exception $e ) {
				$ok = false;
			}
		}
		if ( ! $ok ) {
			if ( file_exists( $dir . $name . '.webp' ) ) {
				wp_delete_file( $dir . $name . '.webp' );
			}
			// Graceful fallback: optimised progressive JPEG.
			$rel      = $name . '.jpg';
			imageinterlace( $out, true );
			$ok       = imagejpeg( $out, $dir . $rel, 82 );
			$out_mime = 'image/jpeg';
		}
		imagedestroy( $out );
		if ( ! $ok || ! file_exists( $dir . $rel ) ) {
			return new WP_Error( 'np_storage', 'ذخیره تصویر با خطا مواجه شد.' );
		}
		@chmod( $dir . $rel, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return array(
			'path'  => $rel,
			'mime'  => $out_mime,
			'bytes' => (int) filesize( $dir . $rel ),
		);
	}

	private static function reencode_with_wp_editor( $tmp ) {
		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'np_corrupt', 'فایل تصویر خراب است یا قابل خواندن نیست.' );
		}
		$editor->resize( self::MAX_EDGE, self::MAX_EDGE, false );
		$editor->set_quality( 80 );
		$name   = bin2hex( random_bytes( 16 ) );
		$target = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ? 'image/webp' : 'image/jpeg';
		$ext    = 'image/webp' === $target ? 'webp' : 'jpg';
		$saved  = $editor->save( self::base_dir() . $name . '.' . $ext, $target );
		if ( is_wp_error( $saved ) ) {
			return new WP_Error( 'np_storage', 'ذخیره تصویر با خطا مواجه شد.' );
		}
		return array(
			'path'  => basename( $saved['path'] ),
			'mime'  => $saved['mime-type'],
			'bytes' => (int) filesize( $saved['path'] ),
		);
	}

	/**
	 * Storage statistics for the admin dashboard.
	 *
	 * @return array{used:int,files:int,original:int,optimised:int,saved:int,tracked:int,engine:string}
	 */
	public static function stats() {
		global $wpdb;
		$r   = NP_Installer::tables()['receipts'];
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(*) AS files, COALESCE(SUM(image_bytes),0) AS used,
			        SUM(image_orig_bytes IS NOT NULL) AS tracked,
			        COALESCE(SUM(CASE WHEN image_orig_bytes IS NOT NULL THEN image_orig_bytes END),0) AS original,
			        COALESCE(SUM(CASE WHEN image_orig_bytes IS NOT NULL THEN image_bytes END),0) AS optimised
			 FROM $r WHERE image_path IS NOT NULL AND image_deleted_at IS NULL", // phpcs:ignore
			ARRAY_A
		);
		$all = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COALESCE(SUM(CASE WHEN image_orig_bytes IS NOT NULL THEN image_orig_bytes - LEAST(image_bytes, image_orig_bytes) END),0) AS saved FROM $r", // phpcs:ignore
			ARRAY_A
		);
		return array(
			'used'      => (int) $row['used'],
			'files'     => (int) $row['files'],
			'original'  => (int) $row['original'],
			'optimised' => (int) $row['optimised'],
			'tracked'   => (int) $row['tracked'],
			'saved'     => (int) $all['saved'],
			'engine'    => self::output_engine(),
		);
	}

	/** Absolute path of a stored receipt image (only basename is trusted). */
	public static function absolute_path( $relative ) {
		$relative = basename( (string) $relative );
		if ( ! preg_match( '/^[a-f0-9]{32}\.(webp|jpg)$/', $relative ) ) {
			return '';
		}
		return self::base_dir() . $relative;
	}

	public static function delete( $relative ) {
		$path = self::absolute_path( $relative );
		if ( $path && file_exists( $path ) ) {
			return wp_delete_file( $path ) || ! file_exists( $path );
		}
		return true;
	}
}

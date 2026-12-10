<?php
/**
 * Detects the active theme's body and heading fonts so plugin pages that do not load the
 * theme stylesheet (the standalone customer link, the reviewer direct link and the plugin's
 * admin screen) still use the same typography as the site.
 *
 * Two sources, in order of preference:
 *  1. Browser detection: the plugin's admin screen loads the site's home page in a hidden,
 *     script-less, same-origin iframe, reads the computed font-family of a paragraph and a
 *     heading plus the matching @font-face rules, and posts them here. Works with classic
 *     themes, block themes and page builders (Elementor global fonts, theme CSS variables).
 *  2. theme.json global styles (block and hybrid themes), resolved server-side.
 *
 * Everything stored is rebuilt from validated parts; raw CSS from the browser is never saved.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Theme_Fonts {

	const OPTION    = 'np_theme_fonts';
	const MAX_FACES = 60;
	const MAX_AGE   = 3 * DAY_IN_SECONDS;
	const GENERIC   = array( 'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-sans-serif', 'ui-serif', 'ui-monospace', 'ui-rounded', 'math', 'emoji', 'fangsong', '-apple-system', 'blinkmacsystemfont' );
	const FORMATS   = array( 'woff2', 'woff', 'truetype', 'opentype', 'embedded-opentype', 'svg', 'collection' );
	/** Font CSS hosts that may be linked when the theme loads fonts from a CDN. */
	const LINK_HOSTS = array( 'fonts.googleapis.com', 'fonts.bunny.net', 'use.typekit.net', 'fonts.cdnfonts.com', 'cdn.jsdelivr.net', 'cdn.fontcdn.ir', 'fontcdn.ir', 'v1.fontapi.ir' );

	/** Identifier of the active theme; detection is redone when it changes. */
	public static function signature() {
		$t = wp_get_theme();
		return get_stylesheet() . '@' . $t->get( 'Version' );
	}

	/** @return array */
	public static function stored() {
		$d = get_option( self::OPTION, array() );
		return is_array( $d ) ? $d : array();
	}

	/** Browser detection result for the current theme, or empty array. */
	public static function browser() {
		$d = self::stored();
		return ( ! empty( $d['theme'] ) && self::signature() === $d['theme'] ) ? $d : array();
	}

	public static function is_stale() {
		$d = self::browser();
		return ! $d || ( time() - (int) ( $d['time'] ?? 0 ) ) > self::MAX_AGE;
	}

	/**
	 * Resolved font-family stack for 'body' or 'heading', or '' when unknown.
	 */
	public static function stack( $which ) {
		$d = self::browser();
		if ( ! empty( $d[ $which ] ) ) {
			return $d[ $which ];
		}
		$json = self::from_theme_json();
		if ( ! empty( $json[ $which ] ) ) {
			return $json[ $which ];
		}
		if ( 'heading' === $which ) {
			return self::stack( 'body' );
		}
		return '';
	}

	/* ------------------------------------------------------------ sanitizing */

	/** Clean one family name; returns '' when unusable. */
	public static function clean_family( $name ) {
		$name = trim( (string) $name, " \t\n\r\0\x0B\"'" );
		$name = preg_replace( '/[^\p{L}\p{N} _\-\.]/u', '', $name );
		$name = trim( preg_replace( '/\s+/', ' ', (string) $name ) );
		return mb_substr( $name, 0, 60 );
	}

	/** Rebuild a safe CSS font-family stack from a browser/theme value. */
	public static function clean_stack( $value ) {
		$value = preg_split( '/[;{}<>\\\\]/', (string) $value )[0]; // A font-family value never contains these.
		$out   = array();
		foreach ( explode( ',', (string) $value ) as $part ) {
			$f = self::clean_family( $part );
			if ( '' === $f ) {
				continue;
			}
			$out[] = in_array( strtolower( $f ), self::GENERIC, true ) ? $f : "'" . $f . "'";
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		if ( ! $out ) {
			return '';
		}
		// Always end with the plugin's Persian-friendly fallbacks.
		return implode( ', ', $out ) . ', var(--np-font-fallback)';
	}

	/** First real family of a stack (for display). */
	public static function primary( $stack ) {
		foreach ( explode( ',', (string) $stack ) as $part ) {
			$f = self::clean_family( $part );
			if ( '' !== $f && 0 !== strpos( trim( $part ), 'var(' ) ) {
				return $f;
			}
		}
		return '';
	}

	private static function clean_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'https', 'http' ) );
		return ( $url && preg_match( '#^https?://#i', $url ) && false === strpbrk( $url, "'\"()\\ " ) ) ? $url : '';
	}

	private static function clean_face( $f ) {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$family = self::clean_family( $f['family'] ?? '' );
		if ( '' === $family ) {
			return null;
		}
		$src = array();
		foreach ( array_slice( (array) ( $f['src'] ?? array() ), 0, 6 ) as $s ) {
			$url    = self::clean_url( is_array( $s ) ? ( $s[0] ?? '' ) : $s );
			$format = is_array( $s ) ? strtolower( (string) ( $s[1] ?? '' ) ) : '';
			if ( '' === $url ) {
				continue;
			}
			$src[] = array( $url, in_array( $format, self::FORMATS, true ) ? $format : '' );
		}
		if ( ! $src ) {
			return null;
		}
		$weight = strtolower( trim( (string) ( $f['weight'] ?? '400' ) ) );
		if ( ! preg_match( '/^(normal|bold|[1-9]00(\s+[1-9]00)?|[1-9]\d{0,2}(\s+[1-9]\d{0,2})?)$/', $weight ) ) {
			$weight = '400';
		}
		$style = strtolower( trim( (string) ( $f['style'] ?? 'normal' ) ) );
		$style = in_array( $style, array( 'normal', 'italic', 'oblique' ), true ) ? $style : 'normal';
		$range = strtoupper( trim( (string) ( $f['range'] ?? '' ) ) );
		$range = preg_match( '/^[U0-9A-F\+\?\-,\s]{1,600}$/', $range ) ? preg_replace( '/\s+/', ' ', $range ) : '';
		return array(
			'family' => $family,
			'src'    => $src,
			'weight' => $weight,
			'style'  => $style,
			'range'  => $range,
		);
	}

	/**
	 * Validate and store a browser detection result.
	 *
	 * @param array $in {body, heading, faces[], links[]}.
	 * @return array Stored data.
	 */
	public static function save_browser( array $in ) {
		$faces = array();
		foreach ( array_slice( (array) ( $in['faces'] ?? array() ), 0, self::MAX_FACES ) as $f ) {
			$c = self::clean_face( $f );
			if ( $c ) {
				$faces[] = $c;
			}
		}
		$links = array();
		foreach ( array_slice( (array) ( $in['links'] ?? array() ), 0, 6 ) as $l ) {
			$url  = self::clean_url( $l );
			$host = $url ? strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) : '';
			if ( $host && in_array( $host, self::LINK_HOSTS, true ) && 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				$links[] = $url;
			}
		}
		$data = array(
			'theme'   => self::signature(),
			'time'    => time(),
			'body'    => self::clean_stack( $in['body'] ?? '' ),
			'heading' => self::clean_stack( $in['heading'] ?? '' ),
			'faces'   => $faces,
			'links'   => array_values( array_unique( $links ) ),
		);
		update_option( self::OPTION, $data, false );
		return $data;
	}

	/* ------------------------------------------------------------ theme.json */

	/** @return array{body?:string,heading?:string} */
	public static function from_theme_json() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array();
		if ( ! function_exists( 'wp_get_global_styles' ) || ! function_exists( 'wp_theme_has_theme_json' ) || ! wp_theme_has_theme_json() ) {
			return $cache;
		}
		// Resolving global styles is costly; cache per theme version (and global-styles edits).
		$key    = 'np_tjfonts_' . md5( self::signature() . '|' . (int) get_option( 'np_gs_rev', 0 ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			$cache = $cached;
			return $cache;
		}
		$body    = self::resolve_preset( wp_get_global_styles( array( 'typography', 'fontFamily' ) ) );
		$heading = self::resolve_preset( wp_get_global_styles( array( 'elements', 'heading', 'typography', 'fontFamily' ) ) );
		if ( '' === $heading ) {
			$heading = self::resolve_preset( wp_get_global_styles( array( 'elements', 'h2', 'typography', 'fontFamily' ) ) );
		}
		if ( '' !== $body ) {
			$cache['body'] = self::clean_stack( $body );
		}
		if ( '' !== $heading ) {
			$cache['heading'] = self::clean_stack( $heading );
		}
		set_transient( $key, $cache, DAY_IN_SECONDS );
		return $cache;
	}

	/** Turn "var:preset|font-family|slug" / "var(--wp--preset--font-family--slug)" into the stack. */
	private static function resolve_preset( $value ) {
		$value = is_string( $value ) ? $value : '';
		if ( preg_match( '/(?:var:preset\|font-family\||--wp--preset--font-family--)([a-z0-9\-_]+)/i', $value, $m ) ) {
			$fams = function_exists( 'wp_get_global_settings' ) ? (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) : array();
			foreach ( $fams as $origin ) {
				foreach ( (array) $origin as $fam ) {
					if ( is_array( $fam ) && isset( $fam['slug'], $fam['fontFamily'] ) && _wp_to_kebab_case( $fam['slug'] ) === strtolower( $m[1] ) ) {
						return (string) $fam['fontFamily'];
					}
				}
			}
			return '';
		}
		return false !== strpos( $value, 'var(' ) ? '' : $value;
	}

	/* ------------------------------------------------------------ output */

	/** True when any plugin font setting inherits the theme font. */
	public static function in_use() {
		return 'inherit' === NP_Settings::get( 'font_body', 'inherit' ) || 'inherit' === NP_Settings::get( 'font_heading', 'inherit' );
	}

	/** @import lines for CDN font stylesheets (must come first in a <style> block). */
	public static function import_css() {
		if ( ! self::in_use() ) {
			return '';
		}
		$css = '';
		foreach ( (array) ( self::browser()['links'] ?? array() ) as $url ) {
			$css .= '@import url("' . esc_url_raw( $url ) . '");';
		}
		return $css;
	}

	/** @font-face rules of the detected theme fonts. */
	public static function face_css() {
		if ( ! self::in_use() ) {
			return '';
		}
		$css = '';
		foreach ( (array) ( self::browser()['faces'] ?? array() ) as $f ) {
			$src = array();
			foreach ( $f['src'] as $s ) {
				$src[] = 'url("' . esc_url_raw( $s[0] ) . '")' . ( $s[1] ? ' format("' . $s[1] . '")' : '' );
			}
			$css .= "@font-face{font-family:'" . self::clean_family( $f['family'] ) . "';src:" . implode( ',', $src ) . ';font-weight:' . $f['weight'] . ';font-style:' . $f['style'] . ';font-display:swap;' . ( $f['range'] ? 'unicode-range:' . $f['range'] . ';' : '' ) . '}';
		}
		if ( '' === $css && self::from_theme_json() && function_exists( 'wp_print_font_faces' ) ) {
			ob_start();
			wp_print_font_faces();
			$css = wp_strip_all_tags( (string) ob_get_clean() );
		}
		return $css;
	}

	/** Admin summary for the appearance tab. */
	public static function summary() {
		$d = self::browser();
		return array(
			'source'  => $d ? 'browser' : ( self::from_theme_json() ? 'theme.json' : '' ),
			'body'    => self::primary( self::stack( 'body' ) ),
			'heading' => self::primary( self::stack( 'heading' ) ),
			'faces'   => count( (array) ( $d['faces'] ?? array() ) ),
			'links'   => count( (array) ( $d['links'] ?? array() ) ),
			'time'    => (int) ( $d['time'] ?? 0 ),
		);
	}
}

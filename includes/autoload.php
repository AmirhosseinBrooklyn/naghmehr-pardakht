<?php
/**
 * Class autoloader: NP_Foo_Bar => includes/class-np-foo-bar.php (or includes/integrations/).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'NP_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		foreach ( array( 'includes/', 'includes/integrations/', 'includes/admin/', 'includes/frontend/' ) as $dir ) {
			$path = NP_DIR . $dir . $file;
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

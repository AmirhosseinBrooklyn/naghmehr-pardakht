<?php
/**
 * Standalone receipt page (no theme header/footer).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_theme_styles = (bool) NP_Settings::get( 'standalone_theme_styles', 1 );
$np_form_html    = NP_Form::shortcode(); // Registers/localizes assets before they are printed.
$np_title        = (string) NP_Settings::get( 'form_title', '' );
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl" class="np-standalone-html">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?php echo esc_attr( NP_Settings::get( 'primary_color', '#630000' ) ); ?>">
<title><?php echo esc_html( ( $np_title ? $np_title : 'ثبت رسید پرداخت' ) . ' | ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
<?php
if ( $np_theme_styles ) {
	// Theme <head> assets only (fonts + base typography). Footer hooks are intentionally not run.
	wp_head();
} elseif ( function_exists( 'wp_site_icon' ) ) {
	wp_site_icon();
}
wp_print_styles( array( 'np-front' ) ); // No-op if wp_head() already printed it.
?>
</head>
<body class="np-standalone np-standalone--form">
<main class="np-standalone__main">
	<?php echo $np_form_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in template. ?>
</main>
<?php wp_print_scripts( array( 'np-form' ) ); ?>
</body>
</html>

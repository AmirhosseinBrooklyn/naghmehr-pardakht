<?php
/**
 * Reviewer direct-link page (no theme chrome). Variables: $can (bool), $error (string).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_body = $can ? NP_Portal::app_html() : '';
wp_enqueue_style( 'np-front' );
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl" class="np-standalone-html">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?php echo esc_attr( NP_Settings::get( 'primary_color', '#630000' ) ); ?>">
<title><?php echo esc_html( 'پنل بررسی رسیدها | ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
<?php
if ( function_exists( 'wp_site_icon' ) ) {
	wp_site_icon();
}
wp_print_styles( array( 'np-front' ) );
?>
</head>
<body class="np-standalone np-standalone--portal">
<main class="np-standalone__main">
	<?php
	if ( $can ) {
		echo $np_body; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in template.
	} else {
		include NP_DIR . 'templates/portal-gate-login.php';
	}
	?>
</main>
<?php
if ( $can ) {
	wp_print_scripts( array( 'np-portal' ) );
}
?>
</body>
</html>

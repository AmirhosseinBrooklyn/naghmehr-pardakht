<?php
/**
 * Email layout. Variables: $title, $inner_html, $color, $logo, $custom_css.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
$np_font = esc_attr( NP_Mailer::FONT );
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?php echo esc_html( $title ); ?></title>
<style>
body { margin:0; padding:0; background:#f4efef; }
body, table, td, div, p, a, span, b, strong, li { font-family:<?php echo NP_Mailer::FONT; // phpcs:ignore WordPress.Security.EscapeOutput -- constant. ?>; }
.np-m-lead { font-size:16px; font-weight:bold; color:#1d1515; }
.np-m-muted { color:#8a8080; font-size:12.5px; }
.np-m-code { font-family:Menlo,Consolas,monospace; background:#f7f1f1; border-radius:6px; padding:2px 8px; }
.np-m-course { padding:8px 0; border-bottom:1px dashed #eee3e3; font-size:14px; color:#1d1515; }
.np-m-amount { padding:8px 0; border-bottom:1px dashed #eee3e3; font-size:13px; color:#6b6060; }
.np-m-guide { font-size:14px; line-height:2; }
.np-m-guide a { color:<?php echo esc_attr( $color ); ?>; }
@media (max-width:600px) { .np-m-wrap { padding:18px 16px !important; } }
<?php echo $custom_css; // phpcs:ignore WordPress.Security.EscapeOutput -- admin CSS, tags stripped on save. ?>
</style>
</head>
<body style="margin:0;padding:0;background:#f4efef;direction:rtl;font-family:<?php echo $np_font; ?>;">
<div style="display:none;max-height:0;overflow:hidden;"><?php echo esc_html( $title ); ?></div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="rtl" style="background:#f4efef;padding:28px 12px;font-family:<?php echo $np_font; ?>;">
	<tr><td align="center">
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;font-family:<?php echo $np_font; ?>;">
			<tr><td style="font-family:<?php echo $np_font; ?>;background:<?php echo esc_attr( $color ); ?>;border-radius:18px 18px 0 0;padding:26px 28px;text-align:center;">
				<?php if ( $logo ) : ?>
					<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $np_site ); ?>" style="max-height:54px;max-width:200px;height:auto;display:inline-block;background:#ffffff;border-radius:10px;padding:8px 12px;">
				<?php else : ?>
					<div style="color:#ffffff;font-size:18px;font-weight:bold;font-family:<?php echo $np_font; ?>;"><?php echo esc_html( $np_site ); ?></div>
				<?php endif; ?>
				<div style="color:#ffffff;opacity:.92;font-size:15px;margin-top:14px;font-weight:bold;font-family:<?php echo $np_font; ?>;"><?php echo esc_html( $title ); ?></div>
			</td></tr>
			<tr><td class="np-m-wrap" style="font-family:<?php echo $np_font; ?>;background:#fbf8f8;padding:28px 30px;color:#3d3535;font-size:14px;line-height:2;text-align:right;direction:rtl;border-left:1px solid #efe7e7;border-right:1px solid #efe7e7;">
				<?php echo $inner_html; // phpcs:ignore WordPress.Security.EscapeOutput -- assembled from escaped fragments in NP_Notifier. ?>
			</td></tr>
			<tr><td style="font-family:<?php echo $np_font; ?>;background:#ffffff;border:1px solid #efe7e7;border-top:0;border-radius:0 0 18px 18px;padding:18px 28px;color:#9a9090;font-size:12px;text-align:center;line-height:1.9;">
				این ایمیل به‌صورت خودکار از طرف <b style="color:#6b6060;"><?php echo esc_html( $np_site ); ?></b> ارسال شده است.<br>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" style="color:<?php echo esc_attr( $color ); ?>;text-decoration:none;"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></a>
			</td></tr>
		</table>
	</td></tr>
</table>
</body>
</html>

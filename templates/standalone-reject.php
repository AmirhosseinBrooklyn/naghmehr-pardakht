<?php
/**
 * Rejection link page (no theme chrome). Variables: $receipt (array|null), $items, $limited (bool).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
wp_enqueue_style( 'np-front' );
$np_logo    = NP_Settings::get( 'form_logo_show', 1 ) ? NP_Mailer::logo_url() : '';
$np_site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
$np_support = NP_Reject_Link::support_url();
$np_form    = NP_Standalone::url();
$np_reason  = $receipt ? trim( (string) $receipt['reject_reason_customer'] ) : '';
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl" class="np-standalone-html">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="<?php echo esc_attr( NP_Settings::get( 'primary_color', '#630000' ) ); ?>">
<title><?php echo esc_html( ( $receipt ? 'نتیجه بررسی رسید' : 'لینک نامعتبر' ) . ' | ' . $np_site ); ?></title>
<?php
if ( function_exists( 'wp_site_icon' ) ) {
	wp_site_icon();
}
wp_print_styles( array( 'np-front' ) );
?>
</head>
<body class="np-standalone np-standalone--reject">
<main class="np-standalone__main">
	<div class="np-root np-form-wrap np-rl" dir="rtl">
		<?php if ( $np_logo ) : ?>
		<div class="np-form-logo"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( $np_logo ); ?>" alt="<?php echo esc_attr( $np_site ); ?>" decoding="async"></a></div>
		<?php endif; ?>

		<?php if ( $receipt ) : ?>
		<section class="np-rl__card" aria-labelledby="np-rl-title">
			<div class="np-rl__icon np-rl__icon--warn" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2v2Zm0-4h-2V7h2v6Z"/></svg>
			</div>
			<h1 id="np-rl-title" class="np-rl__title">رسید شما تأیید نشد</h1>
			<p class="np-rl__lead"><?php echo esc_html( $receipt['first_name'] ); ?> عزیز، رسید پرداخت شما توسط واحد مالی بررسی شد ولی تأیید نشد. توضیحات و جزئیات را در ادامه ببینید.</p>

			<div class="np-rl__reason">
				<h2>دلیل تأیید نشدن</h2>
				<p><?php echo $np_reason ? nl2br( esc_html( $np_reason ) ) : 'توضیحی ثبت نشده است. برای اطلاع از جزئیات با پشتیبانی تماس بگیرید.'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped. ?></p>
			</div>

			<dl class="np-rl__info">
				<div><dt>شناسه رسید</dt><dd dir="ltr" class="np-mono"><?php echo esc_html( $receipt['receipt_uid'] ); ?></dd></div>
				<div><dt>مبلغ</dt><dd><?php echo esc_html( NP_Format::toman( $receipt['amount_toman'] ) ); ?></dd></div>
				<div><dt>تاریخ ثبت</dt><dd><?php echo esc_html( NP_Format::jdate( $receipt['submitted_at'] ) ); ?></dd></div>
				<?php if ( $items ) : ?>
				<div><dt>دوره‌ها</dt><dd><?php echo esc_html( implode( '، ', wp_list_pluck( $items, 'product_name' ) ) ); ?></dd></div>
				<?php endif; ?>
			</dl>

			<div class="np-rl__actions">
				<a class="np-btn np-btn--primary np-btn--block" href="<?php echo esc_url( $np_form ); ?>">ثبت دوباره رسید</a>
				<?php if ( $np_support ) : ?>
				<a class="np-btn np-btn--ghost np-btn--block" href="<?php echo esc_url( $np_support, array( 'https', 'http', 'tel', 'mailto' ) ); ?>" rel="noopener">تماس با پشتیبانی</a>
				<?php endif; ?>
			</div>
			<p class="np-rl__note">هنگام تماس با پشتیبانی، شناسه رسید را اعلام کنید. این صفحه تا <?php echo esc_html( NP_Format::jdate( $receipt['reject_link_expires'], false ) ); ?> در دسترس است.</p>
		</section>
		<?php else : ?>
		<section class="np-rl__card" aria-labelledby="np-rl-title">
			<div class="np-rl__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16Zm.5-13H11v6l5.2 3.2.8-1.3-4.5-2.7V7Z"/></svg>
			</div>
			<?php if ( $limited ) : ?>
				<h1 id="np-rl-title" class="np-rl__title">درخواست‌ها بیش از حد است</h1>
				<p class="np-rl__lead">لطفاً چند دقیقه دیگر دوباره تلاش کنید.</p>
			<?php else : ?>
				<h1 id="np-rl-title" class="np-rl__title">این لینک منقضی شده یا معتبر نیست</h1>
				<p class="np-rl__lead">اطلاعات این لینک برای حفظ حریم خصوصی پس از مدتی حذف می‌شود. اگر هنوز پرداخت شما ثبت نشده است، می‌توانید رسید را دوباره ثبت کنید یا با پشتیبانی تماس بگیرید.</p>
			<?php endif; ?>
			<div class="np-rl__actions">
				<a class="np-btn np-btn--primary np-btn--block" href="<?php echo esc_url( $np_form ); ?>">ثبت رسید پرداخت</a>
				<?php if ( $np_support ) : ?>
				<a class="np-btn np-btn--ghost np-btn--block" href="<?php echo esc_url( $np_support, array( 'https', 'http', 'tel', 'mailto' ) ); ?>" rel="noopener">تماس با پشتیبانی</a>
				<?php endif; ?>
			</div>
		</section>
		<?php endif; ?>
	</div>
</main>
</body>
</html>

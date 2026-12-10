<?php
/**
 * Admin page shell. Variables: $tab, $s (settings), $notices.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap np-admin np-root" dir="rtl">
	<header class="np-a-header">
		<div class="np-a-brand">
			<span class="np-a-logo" aria-hidden="true">ن</span>
			<div>
				<h1>نغمه‌پرداخت</h1>
				<p>مدیریت رسیدهای کارت‌به‌کارت و سفارش‌های ووکامرس</p>
			</div>
		</div>
		<div class="np-a-links">
			<a class="np-btn np-btn--ghost np-btn--sm" href="<?php echo esc_url( NP_Standalone::url() ); ?>" target="_blank" rel="noopener">صفحه ثبت رسید مشتری</a>
			<a class="np-btn np-btn--primary np-btn--sm" href="<?php echo esc_url( NP_Settings::portal_url() ); ?>" target="_blank" rel="noopener">پنل بررسی رسیدها</a>
		</div>
	</header>

	<nav class="np-a-tabs" aria-label="بخش‌های تنظیمات">
		<?php foreach ( NP_Admin::tabs() as $key => $label ) : ?>
			<a href="<?php echo esc_url( NP_Admin::tab_url( $key ) ); ?>" class="np-a-tab<?php echo $key === $tab ? ' is-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php if ( ! empty( $notices['success'] ) ) : ?>
		<div class="np-alert np-alert--success"><?php echo esc_html( $notices['success'] ); ?></div>
	<?php endif; ?>
	<?php if ( ! empty( $notices['errors'] ) ) : ?>
		<div class="np-alert np-alert--error"><?php echo implode( '<br>', array_map( 'esc_html', $notices['errors'] ) ); // phpcs:ignore ?></div>
	<?php endif; ?>

	<div class="np-a-body">
		<?php include NP_DIR . 'templates/admin/tab-' . $tab . '.php'; ?>
	</div>
</div>

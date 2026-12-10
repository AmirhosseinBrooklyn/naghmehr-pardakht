<?php
/**
 * Direct-link reviewer login (username/password from plugin settings). Variables: $error.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_action = remove_query_arg( array( 'np_gate_logout', '_np' ) );
$np_logo   = NP_Mailer::logo_url();
?>
<div class="np-root np-login" dir="rtl">
	<div class="np-card np-login__card">
		<?php if ( $np_logo ) : ?>
			<img class="np-login__logo" src="<?php echo esc_url( $np_logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
		<?php else : ?>
			<div class="np-login__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="28" height="28"><path fill="currentColor" d="M12 1 3 5v6c0 5.6 3.8 10.7 9 12 5.2-1.3 9-6.4 9-12V5l-9-4Zm0 6a3 3 0 1 1 0 6 3 3 0 0 1 0-6Zm0 14c-2.3-.7-4.2-2.3-5.3-4.4 1.4-1.4 3.3-2.1 5.3-2.1s3.9.7 5.3 2.1c-1.1 2.1-3 3.7-5.3 4.4Z"/></svg>
			</div>
		<?php endif; ?>
		<h1 class="np-login__title">پنل بررسی رسیدها</h1>
		<p class="np-login__sub">ورود مخصوص واحد مالی</p>

		<?php if ( ! NP_Portal_Gate::is_configured() ) : ?>
			<div class="np-alert np-alert--info">نام کاربری و رمز عبور پنل هنوز در تنظیمات افزونه (ابزارها ← نغمه‌پرداخت ← پنل بررسی) تعیین نشده است. کارشناسانی که حساب وردپرس با نقش «بررسی‌کننده رسید» دارند می‌توانند <a href="<?php echo esc_url( wp_login_url( NP_Portal_Gate::url() ) ); ?>">از اینجا وارد شوند</a>.</div>
		<?php else : ?>
			<?php if ( $error ) : ?>
				<div class="np-alert np-alert--error" role="alert"><?php echo esc_html( $error ); ?></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( $np_action ); ?>" class="np-gate-form" autocomplete="on">
				<?php wp_nonce_field( 'np_gate_login', '_np_gate' ); ?>
				<label class="np-label" for="np-gate-user">نام کاربری</label>
				<input class="np-input" id="np-gate-user" name="np_gate_user" type="text" dir="ltr" autocomplete="username" required autofocus>
				<label class="np-label" for="np-gate-pass">رمز عبور</label>
				<input class="np-input" id="np-gate-pass" name="np_gate_pass" type="password" dir="ltr" autocomplete="current-password" required>
				<button class="np-btn np-btn--primary np-btn--block" type="submit">ورود به پنل</button>
			</form>
		<?php endif; ?>
	</div>
</div>

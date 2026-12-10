<?php
/**
 * Reviewer portal login (standard WordPress authentication).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_redirect = ( is_ssl() ? 'https://' : 'http://' ) . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) . sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
$np_redirect = wp_validate_redirect( $np_redirect, NP_Settings::portal_url() );
?>
<div class="np-root np-login" dir="rtl">
	<div class="np-card np-login__card">
		<div class="np-login__icon" aria-hidden="true">
			<svg viewBox="0 0 24 24" width="28" height="28"><path fill="currentColor" d="M12 1 3 5v6c0 5.6 3.8 10.7 9 12 5.2-1.3 9-6.4 9-12V5l-9-4Zm0 6a3 3 0 1 1 0 6 3 3 0 0 1 0-6Zm0 14c-2.3-.7-4.2-2.3-5.3-4.4 1.4-1.4 3.3-2.1 5.3-2.1s3.9.7 5.3 2.1c-1.1 2.1-3 3.7-5.3 4.4Z"/></svg>
		</div>
		<h2 class="np-login__title">ورود به پنل بررسی رسیدها</h2>
		<p class="np-login__sub">این بخش فقط برای کارشناسان مالی مجاز است.</p>
		<?php
		wp_login_form(
			array(
				'redirect'       => $np_redirect,
				'label_username' => 'نام کاربری یا ایمیل',
				'label_password' => 'رمز عبور',
				'label_remember' => 'مرا به خاطر بسپار',
				'label_log_in'   => 'ورود',
				'form_id'        => 'np-loginform',
			)
		);
		?>
		<a class="np-login__lost" href="<?php echo esc_url( wp_lostpassword_url( $np_redirect ) ); ?>">رمز عبور را فراموش کرده‌اید؟</a>
	</div>
</div>

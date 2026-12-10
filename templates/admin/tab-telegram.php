<?php
/**
 * Telegram settings.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="telegram">
	<?php wp_nonce_field( 'np_save_telegram' ); ?>
	<section class="np-a-panel">
		<h2>اعلان تلگرام برای رسیدهای جدید</h2>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'telegram_enabled', $s['telegram_enabled'], 'ارسال اعلان تلگرام فعال باشد' ); ?></div>
		<div class="np-a-row"><label for="np-telegram_bot_token">توکن ربات</label><?php NP_Admin::secret( 'telegram_bot_token', '' !== $s['telegram_bot_token'] ); ?><p class="np-a-help">توکن را از ربات <span dir="ltr">@BotFather</span> بگیرید. فقط در پایگاه داده ذخیره می‌شود و در صفحه نمایش داده نمی‌شود.</p></div>
		<div class="np-a-row"><label for="np-telegram_chat_ids">شناسه‌های عددی کاربران تلگرام</label><textarea class="np-a-input" id="np-telegram_chat_ids" name="telegram_chat_ids" rows="3" dir="ltr" placeholder="123456789, 987654321"><?php echo esc_textarea( str_replace( ',', "\n", $s['telegram_chat_ids'] ) ); ?></textarea><p class="np-a-help">هر شناسه در یک خط. شناسه عددی هر نفر را از ربات <span dir="ltr">@userinfobot</span> بگیرید. هر گیرنده باید یک بار ربات شما را Start کند، وگرنه پیام به او نمی‌رسد. با هر رسید جدید، خلاصه رسید و لینک مستقیم تأیید برای این افراد ارسال می‌شود.</p></div>
		<p>
			<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-test="test_telegram">ارسال پیام آزمایشی</button>
			<span class="np-a-result" data-np-test-result></span>
		</p>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

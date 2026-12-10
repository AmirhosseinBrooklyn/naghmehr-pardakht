<?php
/**
 * Kavenegar settings.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_token_help = array(
	'token'   => 'الزامی، بدون فاصله، تا ۱۰۰ کاراکتر',
	'token2'  => 'بدون فاصله، تا ۱۰۰ کاراکتر',
	'token3'  => 'بدون فاصله، تا ۱۰۰ کاراکتر',
	'token10' => 'تا ۵ فاصله، تا ۱۰۰ کاراکتر',
	'token20' => 'تا ۸ فاصله، تا ۱۰۰ کاراکتر',
);
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="sms">
	<?php wp_nonce_field( 'np_save_sms' ); ?>
	<section class="np-a-panel">
		<h2>اتصال به کاوه‌نگار (Verify Lookup)</h2>
		<p class="np-a-help">پیامک‌ها با «الگو»های تأییدشده در پنل کاوه‌نگار فرستاده می‌شوند. نام هر الگو را دقیقاً مثل پنل کاوه‌نگار وارد کنید (حروف کوچک و بزرگ مهم است).</p>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'sms_enabled', $s['sms_enabled'], 'ارسال پیامک تأیید و رد فعال باشد' ); ?></div>
		<div class="np-a-row"><label for="np-kavenegar_api_key">کلید API</label><?php NP_Admin::secret( 'kavenegar_api_key', '' !== $s['kavenegar_api_key'] ); ?><p class="np-a-help">از پنل کاوه‌نگار، بخش «تنظیمات حساب» بردارید. پس از ذخیره دیگر نمایش داده نمی‌شود؛ برای تغییر، کلید جدید را وارد کنید.</p></div>
		<div class="np-a-row"><label for="np-kavenegar_approve_tpl">نام الگوی پیامک تأیید</label><?php NP_Admin::text( 'kavenegar_approve_tpl', $s['kavenegar_approve_tpl'], 'dir="ltr"' ); ?></div>
		<div class="np-a-row"><label for="np-kavenegar_reject_tpl">نام الگوی پیامک رد</label><?php NP_Admin::text( 'kavenegar_reject_tpl', $s['kavenegar_reject_tpl'], 'dir="ltr"' ); ?></div>
	</section>

	<section class="np-a-panel">
		<h2>لینک رد در پیامک</h2>
		<p class="np-a-help">کاوه‌نگار ارسال متن آزاد (مثل دلیل رد) در متغیرها را نمی‌پذیرد. برای همین پیامک رد یک کد کوتاه و یکتا می‌فرستد که با این نشانی ثابت در متن الگو، لینک اختصاصی مشتری را می‌سازد. این نشانی را در متن الگوی رد بگذارید و به‌جای token2، متغیری را بنویسید که در جدول زیر روی «کد لینک اختصاصی رد» تنظیم شده است:</p>
		<div class="np-a-copyrow"><input type="text" class="np-a-input" dir="ltr" readonly value="<?php echo esc_attr( NP_Reject_Link::url_prefix() . '%token2' ); ?>" data-np-copy-input><button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-copy-link>کپی لینک</button></div>
		<p class="np-a-help">نمونه متن الگو:</p>
		<p class="np-a-sample"><bdi dir="ltr">%token10</bdi> عزیز، رسید شما تأیید نشد. جزئیات و ثبت دوباره:<br><bdi dir="ltr"><?php echo esc_html( NP_Reject_Link::url_prefix() ); ?>%token2</bdi></p>
	</section>

	<section class="np-a-panel">
		<h2>نگاشت متغیرهای الگو</h2>
		<p class="np-a-help">مشخص کنید هر متغیر الگو چه مقداری بگیرد. فقط حرف و عدد ارسال می‌شود و علامت‌ها حذف می‌شوند. token تا token3 فاصله نمی‌پذیرند؛ برای نام کامل یا نام دوره‌ها از token10 یا token20 استفاده کنید. اگر token خالی بماند، شناسه رسید فرستاده می‌شود.</p>
		<table class="np-a-table np-a-table--map np-a-table--stack">
			<thead><tr><th>متغیر</th><th>پیامک تأیید</th><th>پیامک رد</th><th>محدودیت</th></tr></thead>
			<tbody>
			<?php foreach ( NP_Settings::TOKEN_NAMES as $np_tn ) : ?>
				<tr>
					<td data-label="متغیر"><code dir="ltr">%<?php echo esc_html( $np_tn ); ?></code></td>
					<td data-label="پیامک تأیید"><?php NP_Admin::token_select( 'kavenegar_tokens_approve', $np_tn, $s['kavenegar_tokens_approve'][ $np_tn ] ?? '' ); ?></td>
					<td data-label="پیامک رد"><?php NP_Admin::token_select( 'kavenegar_tokens_reject', $np_tn, $s['kavenegar_tokens_reject'][ $np_tn ] ?? '' ); ?></td>
					<td data-label="محدودیت" class="np-a-help"><?php echo esc_html( $np_token_help[ $np_tn ] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<div class="np-a-row"><label for="np-kavenegar_custom_text">متن ثابت دلخواه</label><?php NP_Admin::text( 'kavenegar_custom_text', $s['kavenegar_custom_text'] ); ?><p class="np-a-help">یک متن ثابت، مثلاً نام فروشگاه یا مجموعه شما، برای متغیرهایی که روی «متن ثابت دلخواه» گذاشته‌اید.</p></div>
	</section>

	<section class="np-a-panel">
		<h2>ارسال آزمایشی</h2>
		<div class="np-a-row"><label for="np-kavenegar_test_receptor">شماره گیرنده تست</label><?php NP_Admin::text( 'kavenegar_test_receptor', $s['kavenegar_test_receptor'], 'dir="ltr" inputmode="numeric" placeholder="09xxxxxxxxx"' ); ?></div>
		<p>
			<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-test="test_sms" data-event="approved">ارسال تست الگوی تأیید</button>
			<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-test="test_sms" data-event="rejected">ارسال تست الگوی رد</button>
			<span class="np-a-result" data-np-test-result></span>
		</p>
		<p class="np-a-help">اول «ذخیره تنظیمات» را بزنید؛ تست با تنظیمات ذخیره‌شده و داده‌های نمونه انجام می‌شود و هزینه پیامک عادی را دارد.</p>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

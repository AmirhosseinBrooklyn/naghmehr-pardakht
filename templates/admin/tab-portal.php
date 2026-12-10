<?php
/**
 * Reviewer portal direct link + credentials.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form" autocomplete="off">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="portal">
	<?php wp_nonce_field( 'np_save_portal' ); ?>
	<section class="np-a-panel">
		<h2>لینک مستقیم پنل بررسی رسیدها</h2>
		<p class="np-a-help">این لینک را فقط به کارشناسان مالی بدهید. صفحه با نام کاربری و رمز همین بخش باز می‌شود و برای جلوگیری از حدس رمز، بعد از ۵ تلاش ناموفق، ورود از همان اینترنت ۱۵ دقیقه بسته می‌شود.</p>
		<div class="np-a-row">
			<label>لینک فعلی</label>
			<div class="np-a-copyrow"><input type="text" class="np-a-input" dir="ltr" readonly value="<?php echo esc_attr( NP_Portal_Gate::url() ); ?>" data-np-copy-input><button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-copy-link>کپی لینک</button></div>
		</div>
		<div class="np-a-row"><label for="np-portal_slug">نامک آدرس</label><?php NP_Admin::text( 'portal_slug', $s['portal_slug'], 'dir="ltr"' ); ?><p class="np-a-help">بخش آخر لینک، فقط حروف انگلیسی، عدد و خط تیره. با تغییر آن، لینک قبلی دیگر کار نمی‌کند.</p></div>
	</section>
	<section class="np-a-panel">
		<h2>نام کاربری و رمز عبور ورود</h2>
		<div class="np-alert <?php echo NP_Portal_Gate::is_configured() ? 'np-alert--success' : 'np-alert--warn'; ?>">
			<?php echo NP_Portal_Gate::is_configured() ? 'ورود با نام کاربری و رمز پنل فعال است.' : 'هنوز نام کاربری و رمز عبور تعیین نشده؛ فعلاً فقط کاربران وردپرس با نقش «بررسی‌کننده رسید» یا مدیر می‌توانند وارد شوند.'; ?>
		</div>
		<div class="np-a-row"><label for="np-portal_username">نام کاربری</label><?php NP_Admin::text( 'portal_username', $s['portal_username'], 'dir="ltr" autocomplete="off"' ); ?><p class="np-a-help">حداقل ۴ حرف. تا وقتی نام کاربری و رمز تعیین نشده، فقط کاربران وردپرس با نقش «بررسی‌کننده رسید» می‌توانند وارد شوند.</p></div>
		<div class="np-a-row">
			<label for="np-portal_password">رمز عبور</label>
			<input type="password" class="np-a-input" id="np-portal_password" name="portal_password" value="" dir="ltr" autocomplete="new-password" placeholder="<?php echo esc_attr( $s['portal_password_hash'] ? '•••••••• (ذخیره شده | برای تغییر، رمز جدید وارد کنید)' : 'حداقل ۱۰ کاراکتر' ); ?>">
			<p class="np-a-help">برای تغییر، رمز جدید را وارد کنید؛ اگر خالی بماند، رمز فعلی حفظ می‌شود. رمز به‌صورت رمزنگاری‌شده ذخیره می‌شود و با تغییر نام کاربری یا رمز، همه کسانی که وارد شده‌اند خارج می‌شوند.</p>
		</div>
		<div class="np-a-row"><label for="np-portal_session_hours">مدت اعتبار ورود (ساعت)</label><?php NP_Admin::text( 'portal_session_hours', $s['portal_session_hours'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">بعد از این مدت، کارشناس باید دوباره وارد شود. روی دستگاه‌های مشترک عدد کمتری انتخاب کنید.</p></div>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

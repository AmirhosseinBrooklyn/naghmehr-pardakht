<?php
/**
 * Email settings: logo, course access guide (HTML + CSS), tutorial link.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_preview = wp_nonce_url( admin_url( 'admin-post.php?action=np_email_preview' ), 'np_email_preview' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="email">
	<?php wp_nonce_field( 'np_save_email' ); ?>
	<section class="np-a-panel">
		<h2>ارسال ایمیل</h2>
		<p class="np-a-help">ایمیل‌ها از تنظیمات ایمیل خود وردپرس ارسال می‌شوند. اگر ایمیل‌های سایت به اسپم می‌روند یا نمی‌رسند، یک افزونه SMTP نصب کنید. به مشتریانی که ایمیل وارد نکرده‌اند ایمیلی فرستاده نمی‌شود.</p>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'email_enabled', $s['email_enabled'], 'ارسال ایمیل ثبت، تأیید و رد رسید به مشتری' ); ?></div>
		<div class="np-a-row"><label>لوگو</label><p class="np-a-help">لوگوی بالای ایمیل از تب <a href="<?php echo esc_url( NP_Admin::tab_url( 'appearance' ) ); ?>">ظاهر و فونت</a> گرفته می‌شود.</p></div>
		<div class="np-a-row">
			<label for="np-access_tutorial_url">لینک آموزش دسترسی به دوره</label>
			<?php NP_Admin::text( 'access_tutorial_url', $s['access_tutorial_url'], 'dir="ltr" placeholder="https://example.com/how-to-access-courses/"' ); ?>
			<p class="np-a-help">صفحه یا ویدیویی که نشان می‌دهد هنرجو چطور به دوره‌اش برسد. در ایمیل تأیید دکمه «مشاهده آموزش دسترسی به دوره» می‌شود؛ در متن راهنما هم با <code dir="ltr">{access_link}</code> می‌توانید به آن لینک بدهید.</p>
		</div>
	</section>

	<section class="np-a-panel">
		<h2>راهنمای دسترسی به دوره (در ایمیل تأیید)</h2>
		<div class="np-a-row np-a-row--full">
			<label for="np-course_access_text">کد HTML راهنما</label>
			<textarea class="np-a-input np-a-code" id="np-course_access_text" name="course_access_text" rows="9" dir="ltr" spellcheck="false"><?php echo esc_textarea( $s['course_access_text'] ); ?></textarea>
			<p class="np-a-help">این متن در ایمیل تأیید، زیر اطلاعات ورود می‌آید. برای درج اطلاعات مشتری، روی متغیر موردنظر نگه دارید تا معنی‌اش را ببینید و آن را با آکولاد در متن بنویسید:
				<?php foreach ( NP_Notifier::email_placeholders() as $np_k => $np_l ) : ?>
					<code class="np-a-chip" dir="ltr" title="<?php echo esc_attr( $np_l ); ?>">{<?php echo esc_html( $np_k ); ?>}</code>
				<?php endforeach; ?>
			</p>
			<p class="np-a-help"><?php echo current_user_can( 'unfiltered_html' ) ? 'می‌توانید HTML کامل بنویسید.' : 'برای امنیت، فقط تگ‌های ساده متن (مثل p، a، strong، ul و img) ذخیره می‌شوند.'; ?></p>
		</div>
		<div class="np-a-row np-a-row--full">
			<label for="np-email_custom_css">استایل اختصاصی (CSS)</label>
			<textarea class="np-a-input np-a-code" id="np-email_custom_css" name="email_custom_css" rows="7" dir="ltr" spellcheck="false" placeholder=".np-m-guide { background:#fff7f7; padding:12px; border-radius:10px; }"><?php echo esc_textarea( $s['email_custom_css'] ); ?></textarea>
			<p class="np-a-help">اختیاری، برای ظاهر راهنما. کلاس‌های آماده: <code dir="ltr">.np-m-guide</code>، <code dir="ltr">.np-m-access</code>، <code dir="ltr">.np-m-login</code>، <code dir="ltr">.np-m-btn</code>، <code dir="ltr">.np-m-section</code>. بعضی سرویس‌ها مثل Gmail فقط بخشی از CSS را اجرا می‌کنند؛ نتیجه را در پیش‌نمایش پایین ببینید.</p>
		</div>
	</section>
	<p class="np-a-actions np-a-formbar">
		<button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button>
		<a class="np-btn np-btn--ghost" href="<?php echo esc_url( $np_preview ); ?>" target="_blank" rel="noopener">باز کردن پیش‌نمایش در صفحه جدید</a>
	</p>
</form>

<section class="np-a-panel np-a-mailprev">
	<div class="np-a-mailprev__head">
		<h2>پیش‌نمایش ایمیل تأیید</h2>
		<div class="np-a-seg" role="group" aria-label="اندازه پیش‌نمایش">
			<button type="button" class="is-active" data-np-mail-size="desktop">دسکتاپ</button>
			<button type="button" data-np-mail-size="mobile">موبایل</button>
		</div>
	</div>
	<p class="np-a-help">دقیقاً همان ایمیلی که مشتری دریافت می‌کند، با داده‌های نمونه. ایمیل‌ها همیشه با فونت استاندارد Tahoma ارسال می‌شوند تا در همه سرویس‌ها درست نمایش داده شوند. تغییرات بعد از ذخیره در پیش‌نمایش دیده می‌شوند.</p>
	<div class="np-a-mailprev__frame" data-np-mail-frame>
		<iframe src="<?php echo esc_url( $np_preview ); ?>" title="پیش‌نمایش ایمیل تأیید" loading="lazy"></iframe>
	</div>
</section>

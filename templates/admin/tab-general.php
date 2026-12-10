<?php
/**
 * Form, pages, retention and uninstall settings.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_pages = get_pages( array( 'post_status' => 'publish' ) );
$np_next  = wp_next_scheduled( NP_Installer::CRON_HOOK );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="general">
	<?php wp_nonce_field( 'np_save_general' ); ?>
	<section class="np-a-panel">
		<h2>فرم ثبت رسید</h2>
		<div class="np-a-row"><label for="np-form_title">عنوان فرم</label><?php NP_Admin::text( 'form_title', $s['form_title'] ); ?></div>
		<div class="np-a-row"><label for="np-form_intro">متن راهنما</label><textarea class="np-a-input" id="np-form_intro" name="form_intro" rows="2"><?php echo esc_textarea( $s['form_intro'] ); ?></textarea></div>
		<div class="np-a-row"><label for="np-max_upload_mb">حداکثر حجم تصویر (مگابایت)</label><?php NP_Admin::text( 'max_upload_mb', $s['max_upload_mb'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">عکس‌ها بعد از بارگذاری خودکار فشرده می‌شوند، پس عدد بزرگ‌تر مشکلی ایجاد نمی‌کند. سقف سرور شما: <?php echo esc_html( NP_Format::bytes( wp_max_upload_size() ) ); ?></p></div>
		<div class="np-a-row"><label for="np-min_amount">حداقل مبلغ (تومان)</label><?php NP_Admin::text( 'min_amount', $s['min_amount'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">مبلغ کمتر از این در فرم پذیرفته نمی‌شود؛ جلوی اشتباه تایپی مثل جاافتادن صفرها را می‌گیرد.</p></div>
		<div class="np-a-row"><label for="np-max_amount">حداکثر مبلغ (تومان)</label><?php NP_Admin::text( 'max_amount', $s['max_amount'], 'dir="ltr" inputmode="numeric"' ); ?></div>
		<div class="np-a-row"><label for="np-rate_limit_per_hour">حداکثر ارسال از یک IP در ساعت</label><?php NP_Admin::text( 'rate_limit_per_hour', $s['rate_limit_per_hour'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">جلوی ارسال‌های پشت‌سرهم و هرزنامه را می‌گیرد. اگر چند نفر از یک اینترنت (مثلاً یک دفتر) رسید ثبت می‌کنند، عدد را بیشتر کنید.</p></div>
	</section>
	<section class="np-a-panel">
		<h2>لینک مستقیم ثبت رسید برای مشتریان</h2>
		<p class="np-a-help">این لینک را برای مشتریان بفرستید. صفحه‌ای ساده و سبک فقط با کارت بانکی و فرم باز می‌شود، بدون منو، هدر و فوتر سایت.</p>
		<div class="np-a-row">
			<label>لینک فعلی</label>
			<div class="np-a-copyrow"><input type="text" class="np-a-input" dir="ltr" readonly value="<?php echo esc_attr( NP_Standalone::url() ); ?>" data-np-copy-input><button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-copy-link>کپی لینک</button></div>
		</div>
		<div class="np-a-row"><label for="np-standalone_slug">نامک آدرس</label><?php NP_Admin::text( 'standalone_slug', $s['standalone_slug'], 'dir="ltr"' ); ?><p class="np-a-help">بخش آخر لینک؛ مثلاً <code dir="ltr">card-payment</code> می‌شود <code dir="ltr"><?php echo esc_html( home_url( '/card-payment/' ) ); ?></code>. با تغییر آن لینک‌های قبلی کار نمی‌کنند.</p></div>
	</section>
	<section class="np-a-panel">
		<h2>برگه‌ها (اختیاری)</h2>
		<p class="np-a-help">لازم نیست؛ لینک مستقیم بالا کافی است. اگر می‌خواهید فرم داخل یکی از برگه‌های سایت هم باشد، کد کوتاه <code dir="ltr">[naghmeh_pardakht_form]</code> را در آن برگه بگذارید و برگه را اینجا انتخاب کنید.</p>
		<?php foreach ( array( 'form_page_id' => 'برگه فرم ثبت رسید ([naghmeh_pardakht_form])', 'portal_page_id' => 'برگه پنل بررسی ([naghmeh_pardakht_portal])' ) as $np_key => $np_label ) : ?>
		<div class="np-a-row">
			<label for="np-<?php echo esc_attr( $np_key ); ?>"><?php echo esc_html( $np_label ); ?></label>
			<select class="np-a-input" id="np-<?php echo esc_attr( $np_key ); ?>" name="<?php echo esc_attr( $np_key ); ?>">
				<option value="0">انتخاب نشده</option>
				<?php foreach ( $np_pages as $np_p ) : ?>
					<option value="<?php echo esc_attr( $np_p->ID ); ?>" <?php selected( (int) $s[ $np_key ], $np_p->ID ); ?>><?php echo esc_html( $np_p->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php endforeach; ?>
	</section>
	<section class="np-a-panel">
		<h2>نگهداری تصاویر رسید</h2>
		<?php $np_out = NP_Storage::is_outside_webroot(); ?>
		<div class="np-alert <?php echo true === $np_out ? 'np-alert--success' : 'np-alert--warn'; ?>">
			<?php if ( true === $np_out ) : ?>
				تصاویر رسید خارج از پوشه عمومی وب ذخیره می‌شوند و به‌هیچ‌وجه مستقیماً قابل دسترسی نیستند.
			<?php else : ?>
				تصاویر رسید داخل پوشه uploads با نام تصادفی و فایل .htaccess ذخیره می‌شوند. روی وب‌سرور Nginx فایل .htaccess اعمال نمی‌شود؛ برای امنیت کامل ثابت <code dir="ltr">NP_RECEIPTS_DIR</code> را در wp-config.php به مسیری خارج از public_html تعریف کنید یا قانون <code dir="ltr">location ~* /wp-content/uploads/np-receipts- { deny all; }</code> را به Nginx اضافه کنید.
			<?php endif; ?>
		</div>
		<div class="np-a-row"><label for="np-retention_days">مدت نگهداری (روز)</label><?php NP_Admin::text( 'retention_days', $s['retention_days'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">تصویر رسیدها پس از این مدت پاک می‌شود تا فضا آزاد شود. خود رسید، سفارش، حساب مشتری و سوابق مالی باقی می‌مانند.</p></div>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'retention_undecided', $s['retention_undecided'], 'تصویر رسیدهایی که هنوز بررسی نشده‌اند هم پاک شود (پیشنهاد نمی‌شود)' ); ?></div>
		<p class="np-a-help">اجرای بعدی پاک‌سازی خودکار: <?php echo $np_next ? esc_html( NP_Format::jdate( gmdate( 'Y-m-d H:i:s', $np_next ) ) ) : 'زمان‌بندی نشده'; ?></p>
		<p><button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-test="run_cleanup">اجرای پاک‌سازی همین حالا</button> <span class="np-a-result" data-np-test-result></span></p>
	</section>
	<section class="np-a-panel">
		<h2>لینک اختصاصی رد رسید و پشتیبانی</h2>
		<p class="np-a-help">پیامک رد یک لینک کوتاه و اختصاصی دارد. مشتری در آن دلیل رد را می‌بیند و می‌تواند دوباره رسید ثبت کند یا با پشتیبانی تماس بگیرد.</p>
		<div class="np-a-row"><label for="np-support_url">لینک پشتیبانی</label><?php NP_Admin::text( 'support_url', $s['support_url'], 'dir="ltr" placeholder="https://example.com/contact/"' ); ?><p class="np-a-help">نشانی صفحه تماس، لینک واتس‌اپ یا تلگرام، یا شماره تلفن به شکل <code dir="ltr">tel:02112345678</code>. دکمه «تماس با پشتیبانی» در صفحه و ایمیل رد به همین‌جا می‌رود؛ اگر خالی بماند، دکمه نمایش داده نمی‌شود.</p></div>
		<div class="np-a-row"><label for="np-reject_link_days">اعتبار لینک رد (روز)</label><?php NP_Admin::text( 'reject_link_days', $s['reject_link_days'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">پیش‌فرض ۹۰ روز. بعد از آن، لینک و دلیل ردی که مشتری می‌بیند پاک می‌شوند و لینک پیام «منقضی شده» نشان می‌دهد. یادداشت داخلی شما حفظ می‌شود.</p></div>
	</section>
	<section class="np-a-panel">
		<h2>گزارش اعلان‌ها</h2>
		<div class="np-a-row"><label for="np-log_retention_days">حذف خودکار گزارش‌ها پس از (روز)</label><?php NP_Admin::text( 'log_retention_days', $s['log_retention_days'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">پیش‌فرض ۹۰ روز. گزارش‌های قدیمی‌تر هر روز به‌طور خودکار پاک می‌شوند.</p></div>
	</section>
	<section class="np-a-panel np-a-panel--danger">
		<h2>حذف دائمی تراکنش‌ها</h2>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'hard_delete_enabled', $s['hard_delete_enabled'], 'امکان حذف دائمی تراکنش از تب «تراکنش‌ها» فعال باشد' ); ?></div>
		<p class="np-a-help">با روشن کردن این گزینه، در تب «تراکنش‌ها» دکمه «حذف دائمی» ظاهر می‌شود. رسید، تصویر، لینک رد و همه سوابقش برای همیشه پاک می‌شوند و راه بازگشتی نیست. سفارش ووکامرس و حساب مشتری باقی می‌مانند. فقط مدیر کل سایت به این گزینه دسترسی دارد. بعد از کارتان، دوباره خاموشش کنید.</p>
	</section>
	<section class="np-a-panel">
		<h2>حذف افزونه</h2>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'delete_data_on_uninstall', $s['delete_data_on_uninstall'], 'با حذف افزونه، همه رسیدها، تصاویر و تنظیمات آن هم پاک شوند (خاموش بماند تا سوابق مالی حفظ شوند)' ); ?></div>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

<?php if ( current_user_can( 'update_plugins' ) ) : $np_rel = NP_Updater::latest(); ?>
<section class="np-a-panel" id="np-updates" data-np-update-panel>
	<h2>درباره افزونه و به‌روزرسانی</h2>
	<p class="np-a-lead">افزونه نسخه‌های تازه را از صفحه انتشارات گیت‌هاب دریافت می‌کند و با ابزار خود وردپرس نصب می‌کند.</p>
	<div class="np-a-row"><label>نسخه نصب‌شده</label><strong dir="ltr"><?php echo esc_html( NP_VERSION ); ?></strong></div>
	<div class="np-a-row"><label>آخرین نسخه</label><strong dir="ltr" data-np-latest><?php echo is_wp_error( $np_rel ) ? '-' : esc_html( $np_rel['version'] ); ?></strong></div>
	<div class="np-a-row">
		<label>بررسی</label>
		<div>
			<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-update-btn>بررسی به‌روزرسانی</button>
			<span class="np-upd-result<?php echo ( ! is_wp_error( $np_rel ) && NP_Updater::has_update( $np_rel ) ) ? ' is-new' : ''; ?>" data-np-update-out role="status">
				<?php if ( ! is_wp_error( $np_rel ) && NP_Updater::has_update( $np_rel ) ) : ?>
					نسخه <?php echo esc_html( $np_rel['version'] ); ?> آماده نصب است.
					<a class="np-btn np-btn--primary np-btn--xs" href="<?php echo esc_url( NP_Updater::update_url() ); ?>">به‌روزرسانی</a>
					<a href="<?php echo esc_url( $np_rel['url'] ); ?>" target="_blank" rel="noopener noreferrer">یادداشت‌های انتشار</a>
				<?php endif; ?>
			</span>
			<p class="np-a-help">نتیجه بررسی ۶ ساعت ذخیره می‌شود. قبل از به‌روزرسانی از سایت نسخه پشتیبان بگیرید.</p>
		</div>
	</div>
	<div class="np-a-row"><label>پیوندها</label><span><a href="<?php echo esc_url( NP_Updater::repo_url() ); ?>" target="_blank" rel="noopener noreferrer">مخزن گیت‌هاب</a> | <a href="<?php echo esc_url( NP_Updater::repo_url() . '/issues' ); ?>" target="_blank" rel="noopener noreferrer">گزارش مشکل</a> | طراحی شده با 🧡 توسط <a href="https://brklyn.ir" target="_blank" rel="noopener noreferrer">بروکلین</a></span></div>
</section>
<?php endif; ?>

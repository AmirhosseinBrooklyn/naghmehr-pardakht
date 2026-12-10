<?php
/**
 * Bank account settings.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_logo = $s['bank_logo_id'] ? wp_get_attachment_image_url( $s['bank_logo_id'], 'thumbnail' ) : '';
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="bank">
	<?php wp_nonce_field( 'np_save_bank' ); ?>
	<section class="np-a-panel">
		<h2>حساب مقصد</h2>
		<p class="np-a-lead">آنچه مشتری روی کارت بانکی صفحه ثبت رسید می‌بیند.</p>
		<div class="np-a-row"><label for="np-bank_name">نام بانک</label><?php NP_Admin::text( 'bank_name', $s['bank_name'] ); ?><p class="np-a-help">بالای کارت بانکی در صفحه ثبت رسید نوشته می‌شود؛ مثلاً «بانک ملت».</p></div>
		<div class="np-a-row"><label for="np-account_holder">نام صاحب حساب</label><?php NP_Admin::text( 'account_holder', $s['account_holder'] ); ?><p class="np-a-help">روی کارت زیر «به نام» نمایش داده می‌شود تا مشتری مطمئن شود به حساب درست واریز می‌کند.</p></div>
		<div class="np-a-row">
			<label>لوگوی بانک</label>
			<div class="np-a-media" data-np-media>
				<input type="hidden" name="bank_logo_id" value="<?php echo esc_attr( $s['bank_logo_id'] ); ?>">
				<img src="<?php echo esc_url( $np_logo ); ?>" alt="" <?php echo $np_logo ? '' : 'hidden'; ?>>
				<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-media-pick>انتخاب تصویر</button>
				<button type="button" class="np-btn np-btn--danger-ghost np-btn--sm" data-np-media-clear <?php echo $np_logo ? '' : 'hidden'; ?>>حذف</button>
			</div>
		</div>
	</section>

	<section class="np-a-panel">
		<h2>شماره کارت و شبا</h2>
		<div class="np-a-row"><label for="np-card_number">شماره کارت</label><?php NP_Admin::text( 'card_number', $s['card_number'], 'dir="ltr" inputmode="numeric" maxlength="19" placeholder="6037 9900 0000 0000"' ); ?><p class="np-a-help">۱۶ رقم، با یا بدون فاصله. ارقام فارسی هم قبول است. مشتری با دکمه «کپی» آن را بدون فاصله کپی می‌کند.</p></div>
		<div class="np-a-row"><label for="np-iban">شماره شبا (IBAN)</label><?php NP_Admin::text( 'iban', $s['iban'], 'dir="ltr" maxlength="34" placeholder="IR000000000000000000000000"' ); ?><p class="np-a-help">اختیاری. با IR شروع می‌شود و هنگام ذخیره درستی آن بررسی می‌شود، پس شبای اشتباه ذخیره نمی‌شود.</p></div>
		<div class="np-a-row np-a-row--switch">
			<?php NP_Admin::checkbox( 'show_card_and_iban', $s['show_card_and_iban'], 'نمایش هم‌زمان شماره کارت و شبا' ); ?>
			<p class="np-a-help">شبا زیر شماره کارت و هم‌عرض با آن نوشته می‌شود و دکمه «کپی شبا» کنار «کپی شماره کارت» اضافه می‌شود. وقتی روشن است، آستانه نمایش شبا (پایین) اثری ندارد. هر دو شماره باید وارد شده باشند.</p>
		</div>
		<div class="np-a-row"><label for="np-iban_threshold">آستانه نمایش شبا (تومان)</label><?php NP_Admin::text( 'iban_threshold', $s['iban_threshold'], 'dir="ltr" inputmode="numeric"' ); ?><p class="np-a-help">اگر مبلغی که مشتری وارد می‌کند به این عدد برسد، کارت به‌جای شماره کارت، شماره شبا را نشان می‌دهد (برای واریزهای بزرگ‌تر از سقف کارت‌به‌کارت). ۰ یعنی همیشه شماره کارت. فقط وقتی کار می‌کند که شبا وارد شده باشد.</p></div>
	</section>

	<section class="np-a-panel">
		<h2>متن زیر کارت</h2>
		<div class="np-a-row"><label for="np-account_description">توضیحات حساب (اختیاری)</label><textarea class="np-a-input" id="np-account_description" name="account_description" rows="2"><?php echo esc_textarea( $s['account_description'] ); ?></textarea><p class="np-a-help">یک جمله کوتاه زیر کارت، مثلاً «لطفاً پس از واریز، رسید را همین‌جا ثبت کنید». اگر خالی بماند، چیزی نمایش داده نمی‌شود.</p></div>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

<?php
/**
 * Order & customer settings.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="orders">
	<?php wp_nonce_field( 'np_save_orders' ); ?>
	<section class="np-a-panel">
		<h2>سفارش ووکامرس</h2>
		<div class="np-a-row">
			<label for="np-order_status">وضعیت سفارش پس از تأیید رسید</label>
			<select class="np-a-input" id="np-order_status" name="order_status">
				<?php foreach ( NP_Settings::ALLOWED_STATUS as $np_st ) : ?>
					<option value="<?php echo esc_attr( $np_st ); ?>" <?php selected( $s['order_status'], $np_st ); ?>><?php echo esc_html( $np_statuses[ 'wc-' . $np_st ] ?? $np_st ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="np-a-help">با تأیید رسید، سفارش پرداخت‌شده ثبت می‌شود و سپس به این وضعیت می‌رود. «تکمیل‌شده» معمولاً بهترین گزینه است، چون دسترسی به دوره‌ها بلافاصله فعال می‌شود.</p>
		</div>
	</section>
	<section class="np-a-panel">
		<h2>تبدیل واحد پول</h2>
		<div class="np-alert <?php echo NP_Currency::is_configured() ? 'np-alert--info' : 'np-alert--warn'; ?>"><?php echo esc_html( NP_Currency::describe() ); ?></div>
		<div class="np-a-row">
			<label>حالت تبدیل تومان به واحد پول فروشگاه</label>
			<label class="np-a-check"><input type="radio" name="currency_mode" value="auto" <?php checked( $s['currency_mode'], 'auto' ); ?>> خودکار بر اساس تنظیم ووکامرس (IRT=۱، IRR=۱۰، IRHT=۰٫۰۰۱، IRHR=۰٫۰۱)</label>
			<label class="np-a-check"><input type="radio" name="currency_mode" value="manual" <?php checked( $s['currency_mode'], 'manual' ); ?>> دستی</label>
		</div>
		<div class="np-a-row"><label for="np-currency_multiplier">ضریب دستی (واحد پول فروشگاه به ازای ۱ تومان)</label><?php NP_Admin::text( 'currency_multiplier', $s['currency_multiplier'], 'dir="ltr"' ); ?><p class="np-a-help">فقط در حالت دستی. مثلاً اگر فروشگاه به ریال است، ۱۰ وارد کنید. اگر این عدد اشتباه باشد، مبلغ سفارش‌ها اشتباه ثبت می‌شود؛ در حالت خودکار نیازی به آن نیست.</p></div>
		<?php if ( function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() ) : ?>
			<div class="np-alert np-alert--warn">مالیات در ووکامرس فعال است. مبلغ واریزی مشتری مبلغ نهایی (شامل مالیات) در نظر گرفته می‌شود؛ اگر جمع سفارش دقیقاً با مبلغ واریزی برابر نشود، سفارش ساخته نمی‌شود و رسید برای بررسی دستی علامت می‌خورد.</div>
		<?php endif; ?>
	</section>
	<section class="np-a-panel">
		<h2>حساب کاربری</h2>
		<div class="np-a-row"><label for="np-fallback_email_domain">دامنه ایمیل جایگزین</label><?php NP_Admin::text( 'fallback_email_domain', $s['fallback_email_domain'], 'dir="ltr" placeholder="' . esc_attr( NP_Accounts::fallback_domain() ) . '"' ); ?><p class="np-a-help">ووکامرس برای هر حساب ایمیل لازم دارد. برای مشتریانی که ایمیل وارد نکرده‌اند، ایمیلی مثل <code dir="ltr">09xxxxxxxxx@<?php echo esc_html( NP_Accounts::fallback_domain() ); ?></code> ساخته می‌شود. به این نشانی ایمیلی فرستاده نمی‌شود. اگر خالی بماند، دامنه همین سایت استفاده می‌شود.</p></div>
		<p class="np-a-help">اگر مشتری از قبل حساب داشته باشد، با تأیید رسید، رمز حسابش به رمزی که در فرم وارد کرده تغییر می‌کند تا با همان وارد شود. رمز حساب مدیران و کارکنان سایت هرگز تغییر نمی‌کند.</p>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

<?php
/**
 * Analytics dashboard.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_products = function_exists( 'wc_get_product' ) ? array_filter( array_map( 'wc_get_product', NP_Settings::visible_products() ) ) : array();
$np_jy = NP_Validator::to_persian_digits( substr( NP_Validator::normalize_digits( NP_Format::jdate( NP_Format::now_utc(), false ) ), 0, 4 ) );
?>
<form class="np-a-filters" data-np-analytics-filters>
	<label><span>از تاریخ</span><input class="np-a-input" name="date_from" placeholder="<?php echo esc_attr( $np_jy . '/۰۱/۰۱' ); ?>" dir="ltr"></label>
	<label><span>تا تاریخ</span><input class="np-a-input" name="date_to" placeholder="<?php echo esc_attr( $np_jy . '/۱۲/۲۹' ); ?>" dir="ltr"></label>
	<label><span>وضعیت</span>
		<select class="np-a-input" name="status">
			<option value="">همه</option>
			<?php foreach ( NP_Format::status_labels() as $k => $l ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><span>دوره</span>
		<select class="np-a-input" name="product_id">
			<option value="">همه دوره‌ها</option>
			<?php foreach ( $np_products as $p ) : ?>
				<option value="<?php echo esc_attr( $p->get_id() ); ?>"><?php echo esc_html( $p->get_name() ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><span>بررسی‌کننده</span>
		<select class="np-a-input" name="reviewer_id">
			<option value="">همه</option>
			<?php foreach ( NP_Analytics::reviewer_options() as $id => $name ) : ?>
				<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><span>حداقل مبلغ (تومان)</span><input class="np-a-input" name="amount_min" inputmode="numeric" dir="ltr"></label>
	<label><span>حداکثر مبلغ (تومان)</span><input class="np-a-input" name="amount_max" inputmode="numeric" dir="ltr"></label>
	<button class="np-btn np-btn--primary np-btn--sm" type="submit">اعمال فیلتر</button>
</form>

<?php if ( ! NP_Currency::is_configured() && function_exists( 'WC' ) ) : ?>
	<div class="np-alert np-alert--warn"><?php echo esc_html( NP_Currency::describe() ); ?></div>
<?php endif; ?>

<div class="np-a-cards" data-np-cards><div class="np-skeleton"></div></div>

<div class="np-a-grid">
	<section class="np-a-panel np-a-panel--wide">
		<h2>روند ثبت و تأیید رسیدها</h2>
		<div class="np-a-legend"><span class="is-a">رسیدهای ثبت‌شده</span><span class="is-b">تأییدشده</span></div>
		<div class="np-a-chart" data-np-chart-series></div>
	</section>
	<section class="np-a-panel">
		<h2>وضعیت رسیدها</h2>
		<div class="np-a-chart" data-np-chart-status></div>
	</section>
	<section class="np-a-panel">
		<h2>محبوب‌ترین دوره‌ها</h2>
		<div data-np-top></div>
	</section>
	<section class="np-a-panel">
		<h2>عملکرد بررسی‌کنندگان</h2>
		<div data-np-reviewers></div>
	</section>
</div>

<?php
$np_st  = NP_Storage::stats();
$np_fa  = array( 'NP_Validator', 'to_persian_digits' );
$np_sz  = array( 'NP_Format', 'bytes' );
$np_pct = $np_st['original'] > 0 ? (int) round( 100 * ( 1 - $np_st['optimised'] / $np_st['original'] ) ) : 0;
$np_eng = array(
	'gd-webp'      => 'WebP (GD)',
	'imagick-webp' => 'WebP (Imagick)',
	'gd-jpeg'      => 'JPEG بهینه (سرور از WebP پشتیبانی نمی‌کند)',
	'wp-editor'    => 'ویرایشگر تصویر وردپرس',
);
?>
<section class="np-a-panel np-a-storage">
	<h2>فضای ذخیره‌سازی تصاویر رسید</h2>
	<div class="np-a-cards np-a-cards--storage">
		<div class="np-a-card np-a-card--total"><div class="np-a-card__label">فضای اشغال‌شده</div><div class="np-a-card__value"><?php echo esc_html( call_user_func( $np_sz, $np_st['used'] ) ); ?></div><div class="np-a-card__sub"><?php echo esc_html( call_user_func( $np_fa, number_format( $np_st['files'] ) ) ); ?> تصویر نگهداری‌شده</div></div>
		<div class="np-a-card np-a-card--approved"><div class="np-a-card__label">صرفه‌جویی با بهینه‌سازی</div><div class="np-a-card__value"><?php echo esc_html( call_user_func( $np_sz, $np_st['saved'] ) ); ?></div><div class="np-a-card__sub"><?php echo $np_st['tracked'] ? esc_html( call_user_func( $np_fa, $np_pct ) . '٪ کوچک‌تر از فایل‌های اصلی' ) : 'برای رسیدهای ثبت‌شده از این نسخه به بعد'; ?></div></div>
		<div class="np-a-card"><div class="np-a-card__label">حجم اصلی ← بهینه‌شده</div><div class="np-a-card__value np-a-card__value--sm"><?php echo esc_html( call_user_func( $np_sz, $np_st['original'] ) . ' ← ' . call_user_func( $np_sz, $np_st['optimised'] ) ); ?></div><div class="np-a-card__sub"><?php echo esc_html( call_user_func( $np_fa, number_format( $np_st['tracked'] ) ) ); ?> تصویر با حجم اصلی ثبت‌شده</div></div>
		<div class="np-a-card"><div class="np-a-card__label">فرمت خروجی سرور</div><div class="np-a-card__value np-a-card__value--sm"><?php echo esc_html( $np_eng[ $np_st['engine'] ] ?? $np_st['engine'] ); ?></div><div class="np-a-card__sub">حداکثر ضلع ۲۴۰۰ پیکسل، فراداده حذف می‌شود</div></div>
	</div>
	<?php if ( $np_st['original'] > 0 ) : ?>
	<div class="np-a-meter" role="img" aria-label="<?php echo esc_attr( 'حجم بهینه‌شده ' . $np_pct . ' درصد کمتر' ); ?>"><i style="width:<?php echo esc_attr( max( 2, 100 - $np_pct ) ); ?>%"></i></div>
	<p class="np-a-help">نوار سبز حجم فعلی تصاویر را نسبت به فایل‌های اصلی نشان می‌دهد؛ هرچه کوتاه‌تر، صرفه‌جویی بیشتر.</p>
	<?php endif; ?>
</section>

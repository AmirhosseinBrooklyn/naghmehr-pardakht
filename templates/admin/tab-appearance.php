<?php
/**
 * Appearance: brand logo, theme font detection, heading/body fonts, font uploads, brand color.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_fonts   = NP_Fonts::all();
$np_logo    = NP_Mailer::logo_url();
$np_own     = $s['email_logo_id'] ? wp_get_attachment_image_url( $s['email_logo_id'], 'medium' ) : '';
$np_tf      = NP_Theme_Fonts::summary();
$np_fa      = array( 'NP_Validator', 'to_persian_digits' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-form">
	<input type="hidden" name="action" value="np_save_settings">
	<input type="hidden" name="section" value="appearance">
	<?php wp_nonce_field( 'np_save_appearance' ); ?>
	<section class="np-a-panel">
		<h2>لوگو</h2>
		<div class="np-a-row">
			<label>لوگوی برند</label>
			<div class="np-a-media" data-np-media data-title="انتخاب لوگو">
				<input type="hidden" name="email_logo_id" value="<?php echo esc_attr( $s['email_logo_id'] ); ?>">
				<img src="<?php echo esc_url( $np_own ); ?>" alt="" <?php echo $np_own ? '' : 'hidden'; ?> class="np-a-media--wide">
				<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-media-pick>انتخاب لوگو</button>
				<button type="button" class="np-btn np-btn--danger-ghost np-btn--sm" data-np-media-clear <?php echo $np_own ? '' : 'hidden'; ?>>حذف</button>
			</div>
			<p class="np-a-help">بالای ایمیل‌ها، صفحه ثبت رسید و پنل بررسی نمایش داده می‌شود. اگر انتخاب نکنید، لوگوی قالب سایت استفاده می‌شود<?php echo ( ! $np_own && $np_logo ) ? ' (اکنون: لوگوی قالب)' : ''; ?>. بهترین نتیجه: PNG با پس‌زمینه شفاف و عرض دست‌کم ۴۰۰ پیکسل.</p>
		</div>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'form_logo_show', $s['form_logo_show'], 'نمایش لوگو در بالای صفحه ثبت رسید' ); ?></div>
	</section>

	<section class="np-a-panel">
		<h2>طرح کارت بانکی</h2>
		<p class="np-a-help">ظاهر کارت بانکی در صفحه ثبت رسید. روی هر طرح بزنید تا پیش‌نمایش را ببینید؛ برای اعمال، «ذخیره تنظیمات» را بزنید.</p>
		<div class="np-a-cardthemes" data-np-card-themes>
			<div class="np-root np-a-cardprev" data-np-card-preview>
				<?php
				$bank     = NP_Form::bank_data();
				$bank     = array_merge( $bank, array( 'card' => $bank['card'] ? $bank['card'] : '6037990000000000', 'holder' => $bank['holder'] ? $bank['holder'] : 'نام صاحب حساب', 'iban' => '' ) );
				$np_theme = $s['card_theme'];
				include NP_DIR . 'templates/partials/bankcard.php';
				?>
			</div>
			<div class="np-a-themelist" role="radiogroup" aria-label="طرح کارت">
				<?php foreach ( NP_Settings::card_themes() as $np_k => $np_l ) : ?>
				<label class="np-a-theme">
					<input type="radio" name="card_theme" value="<?php echo esc_attr( $np_k ); ?>" <?php checked( $s['card_theme'], $np_k ); ?>>
					<span class="np-a-theme__swatch np-bankcard np-bankcard--<?php echo esc_attr( $np_k ); ?>" aria-hidden="true"><span class="np-bankcard__deco"></span></span>
					<span class="np-a-theme__name"><?php echo esc_html( $np_l ); ?></span>
				</label>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="np-a-panel" data-np-theme-fonts>
		<h2>فونت قالب سایت</h2>
		<?php if ( $np_tf['body'] ) : ?>
			<div class="np-a-tfonts">
				<div class="np-a-tfont"><span>فونت تیترها</span><strong dir="ltr" style="font-family:<?php echo esc_attr( NP_Theme_Fonts::stack( 'heading' ) ); ?>"><?php echo esc_html( $np_tf['heading'] ); ?></strong></div>
				<div class="np-a-tfont"><span>فونت متن</span><strong dir="ltr" style="font-family:<?php echo esc_attr( NP_Theme_Fonts::stack( 'body' ) ); ?>"><?php echo esc_html( $np_tf['body'] ); ?></strong></div>
			</div>
			<p class="np-a-help">
				<?php
				if ( 'browser' === $np_tf['source'] ) {
					echo esc_html( call_user_func( $np_fa, sprintf( 'تشخیص از صفحه اصلی سایت در %s | %d فایل فونت', NP_Format::jdate( gmdate( 'Y-m-d H:i:s', $np_tf['time'] ) ), $np_tf['faces'] + $np_tf['links'] ) ) );
				} else {
					echo esc_html( 'تشخیص از تنظیمات قالب (theme.json)' );
				}
				?>
			</p>
		<?php else : ?>
			<p class="np-a-help">هنوز فونت قالب پیدا نشده است. دکمه زیر صفحه اصلی سایت را بررسی می‌کند و چند ثانیه طول می‌کشد.</p>
		<?php endif; ?>
		<p class="np-a-help">وقتی فونت‌ها روی «ارث‌بری از قالب سایت» باشند، همین فونت‌ها در صفحه ثبت رسید، پنل بررسی و این صفحه استفاده می‌شوند. اگر قالب سایت را عوض کنید، دوباره خودکار تشخیص داده می‌شود.</p>
		<div class="np-a-inline-actions">
			<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-detect-fonts>تشخیص دوباره فونت قالب</button>
			<span class="np-a-result" data-np-detect-result role="status"></span>
		</div>
	</section>

	<section class="np-a-panel">
		<h2>فونت رابط‌های افزونه</h2>
		<?php foreach ( array( 'font_heading' => 'فونت تیترها', 'font_body' => 'فونت متن' ) as $np_key => $np_label ) : ?>
			<div class="np-a-row">
				<label for="np-<?php echo esc_attr( $np_key ); ?>"><?php echo esc_html( $np_label ); ?></label>
				<select class="np-a-input" id="np-<?php echo esc_attr( $np_key ); ?>" name="<?php echo esc_attr( $np_key ); ?>">
					<?php foreach ( NP_Settings::font_choices() as $k => $l ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s[ $np_key ], $k ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endforeach; ?>
		<div class="np-a-row"><label for="np-font_custom">نام فونت دلخواه</label><?php NP_Admin::text( 'font_custom', $s['font_custom'], 'dir="ltr" placeholder="YekanBakh"' ); ?><p class="np-a-help">فقط وقتی یکی از فونت‌ها روی «نام فونت دلخواه» باشد. فونت باید از قبل در سایت بارگذاری شده باشد، وگرنه فونت پیش‌فرض نمایش داده می‌شود.</p></div>
		<div class="np-a-preview">
			<div class="np-a-preview__h" style="font-family:<?php echo esc_attr( NP_Settings::heading_font_css() ); ?>">ثبت رسید پرداخت کارت‌به‌کارت</div>
			<div class="np-a-preview__b" style="font-family:<?php echo esc_attr( NP_Settings::font_css() ); ?>">نمونه متن فرم: مبلغ را به حساب زیر واریز کنید و تصویر رسید را بارگذاری کنید. ۱۲۳۴۵۶۷۸۹۰</div>
		</div>
		<div class="np-a-row"><?php NP_Admin::checkbox( 'standalone_theme_styles', $s['standalone_theme_styles'], 'استایل‌های کامل قالب در صفحه ثبت رسید هم بارگذاری شود (معمولاً لازم نیست و صفحه را کندتر می‌کند)' ); ?></div>
	</section>
	<section class="np-a-panel">
		<h2>رنگ اصلی</h2>
		<div class="np-a-row">
			<label for="np-primary_color">رنگ برند</label>
			<input type="color" id="np-primary_color" name="primary_color" value="<?php echo esc_attr( $s['primary_color'] ); ?>">
			<p class="np-a-help">رنگ دکمه‌ها، عنوان‌ها و کارت زرشکی. پیش‌فرض <code dir="ltr">#630000</code> (زرشکی).</p>
		</div>
	</section>
	<div class="np-a-formbar"><button class="np-btn np-btn--primary" type="submit">ذخیره تنظیمات</button></div>
</form>

<section class="np-a-panel">
	<h2>بارگذاری فونت</h2>
	<p class="np-a-help">اگر فونت قالب درست تشخیص داده نشد، فایل فونت را اینجا بارگذاری کنید (WOFF2 بهتر است؛ WOFF، TTF و OTF هم قبول است، تا ۵ مگابایت). برای هر ضخامت، مثلاً معمولی و ضخیم، یک فایل با همان نام خانواده بارگذاری کنید. فونت فقط در صفحه‌های افزونه بارگذاری می‌شود و بقیه سایت را کند نمی‌کند. فقط فونتی را بارگذاری کنید که مجوز استفاده‌اش را دارید.</p>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="np-a-fontup">
		<input type="hidden" name="action" value="np_font_upload">
		<?php wp_nonce_field( 'np_font_upload' ); ?>
		<label><span>نام خانواده (انگلیسی)</span><input class="np-a-input" name="font_family_name" dir="ltr" required placeholder="YekanBakh"></label>
		<label><span>وزن</span>
			<select class="np-a-input" name="font_weight">
				<?php foreach ( array( 300 => 'نازک (300)', 400 => 'معمولی (400)', 500 => 'متوسط (500)', 600 => 'نیمه‌ضخیم (600)', 700 => 'ضخیم (700)', 800 => 'خیلی ضخیم (800)', 900 => 'سیاه (900)' ) as $w => $l ) : ?>
					<option value="<?php echo esc_attr( $w ); ?>" <?php selected( 400, $w ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span>سبک</span><select class="np-a-input" name="font_style"><option value="normal">معمولی</option><option value="italic">ایتالیک</option></select></label>
		<label><span>فایل</span><input class="np-a-input" type="file" name="font_file" accept=".woff2,.woff,.ttf,.otf" required></label>
		<button class="np-btn np-btn--primary np-btn--sm" type="submit">بارگذاری</button>
	</form>
	<?php if ( $np_fonts ) : ?>
	<div class="np-a-scroll">
		<table class="np-a-table np-a-table--stack">
			<thead><tr><th>خانواده</th><th>وزن / سبک</th><th>فرمت</th><th>پیش‌نمایش</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $np_fonts as $f ) : ?>
				<tr>
					<td data-label="خانواده"><span dir="ltr"><?php echo esc_html( $f['family'] ); ?></span></td>
					<td data-label="وزن"><?php echo esc_html( $f['weight'] . ' / ' . ( 'italic' === $f['style'] ? 'ایتالیک' : 'معمولی' ) ); ?></td>
					<td data-label="فرمت"><?php echo esc_html( strtoupper( $f['format'] ) ); ?></td>
					<td data-label="پیش‌نمایش" style="font-family:'<?php echo esc_attr( $f['family'] ); ?>';font-weight:<?php echo (int) $f['weight']; ?>;font-size:16px;">نغمه‌پرداخت ۱۲۳۴</td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('این فونت حذف شود؟');">
							<input type="hidden" name="action" value="np_font_delete">
							<input type="hidden" name="font_file" value="<?php echo esc_attr( $f['file'] ); ?>">
							<?php wp_nonce_field( 'np_font_delete' ); ?>
							<button class="np-btn np-btn--danger-ghost np-btn--xs" type="submit">حذف</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>

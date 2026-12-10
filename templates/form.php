<?php
/**
 * Customer receipt form. Variables: $products, $bank.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_title = (string) NP_Settings::get( 'form_title', '' );
$np_intro = (string) NP_Settings::get( 'form_intro', '' );
$np_logo  = NP_Settings::get( 'form_logo_show', 1 ) ? NP_Mailer::logo_url() : '';
?>
<div class="np-root np-form-wrap" dir="rtl">
	<?php if ( $np_logo ) : ?>
	<div class="np-form-logo">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>"><img src="<?php echo esc_url( $np_logo ); ?>" alt="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>" decoding="async"></a>
	</div>
	<?php endif; ?>
	<?php if ( $np_title || $np_intro ) : ?>
	<header class="np-form-head">
		<?php if ( $np_title ) : ?><h2 class="np-form-title"><?php echo esc_html( $np_title ); ?></h2><?php endif; ?>
		<?php if ( $np_intro ) : ?><p class="np-form-intro"><?php echo esc_html( $np_intro ); ?></p><?php endif; ?>
	</header>
	<?php endif; ?>

	<?php include NP_DIR . 'templates/partials/bankcard.php'; ?>
	<?php if ( '' !== trim( (string) $bank['description'] ) ) : ?>
	<p class="np-bank-hint"><?php echo esc_html( $bank['description'] ); ?></p>
	<?php endif; ?>

	<?php if ( empty( $products ) ) : ?>
		<div class="np-alert np-alert--info">در حال حاضر دوره‌ای برای ثبت رسید فعال نشده است.</div>
	<?php else : ?>
	<form class="np-form" novalidate enctype="multipart/form-data" data-np-form>
		<div class="np-alert np-alert--error" data-np-form-error role="alert" hidden></div>

		<!-- 1. Receipt image -->
		<div class="np-field" data-field="receipt">
			<label class="np-label" for="np-receipt">تصویر رسید پرداخت <span class="np-req">*</span></label>
			<label class="np-drop" for="np-receipt" data-np-drop>
				<input id="np-receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp" class="np-drop__input" required>
				<span class="np-drop__empty">
					<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><path fill="currentColor" d="M19 7v2.99s-1.99.01-2 0V7h-3s.01-1.99 0-2h3V2h2v3h3v2h-3Zm-3 4V8h-3V5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8h-3ZM5 19l3-4 2 3 3-4 4 5H5Z"/></svg>
					<strong>تصویر رسید را انتخاب کنید یا اینجا رها کنید</strong>
					<small>JPG، PNG یا WebP | حداکثر <?php echo esc_html( NP_Validator::to_persian_digits( (int) NP_Settings::get( 'max_upload_mb', 10 ) ) ); ?> مگابایت</small>
				</span>
				<span class="np-drop__preview" hidden>
					<img alt="پیش‌نمایش رسید" data-np-preview>
					<span class="np-drop__meta"><span data-np-file-name></span><em>برای تغییر تصویر کلیک کنید</em></span>
				</span>
			</label>
			<p class="np-msg" data-np-msg></p>
		</div>

		<!-- 2. Amount -->
		<div class="np-field" data-field="amount">
			<label class="np-label" for="np-amount">مبلغ واریزی <span class="np-req">*</span></label>
			<div class="np-input-wrap np-input-wrap--suffix">
				<input id="np-amount" name="amount" type="text" inputmode="numeric" autocomplete="off" class="np-input np-input--amount" placeholder="مثلاً ۵٬۰۰۰٬۰۰۰" dir="ltr" required>
				<span class="np-suffix">تومان</span>
			</div>
			<p class="np-msg" data-np-msg></p>
		</div>

		<!-- 3. Courses -->
		<fieldset class="np-field" data-field="products">
			<legend class="np-label">دوره‌های خریداری‌شده <span class="np-req">*</span></legend>
			<div class="np-courses">
				<?php foreach ( $products as $p ) : ?>
				<label class="np-course">
					<input type="checkbox" name="products[]" value="<?php echo esc_attr( $p['id'] ); ?>" class="np-course__check">
					<span class="np-course__box" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2Z"/></svg></span>
					<?php if ( $p['image'] ) : ?><img class="np-course__img" src="<?php echo esc_url( $p['image'] ); ?>" alt="" loading="lazy"><?php endif; ?>
					<span class="np-course__body">
						<span class="np-course__name"><?php echo esc_html( $p['name'] ); ?></span>
						<?php if ( empty( $p['hide_price'] ) ) : ?><span class="np-course__price"><?php echo esc_html( NP_Format::toman( $p['price_toman'] ) ); ?></span><?php endif; ?>
					</span>
				</label>
				<?php endforeach; ?>
			</div>
			<div class="np-alloc" data-np-alloc hidden>
				<div class="np-alloc__title">تقسیم مبلغ واریزی بین دوره‌ها</div>
				<div class="np-alloc__rows" data-np-alloc-rows></div>
				<p class="np-alloc__note">مبلغ واریزی به‌طور مساوی بین دوره‌ها تقسیم می‌شود و در صورت نیاز توسط واحد مالی اصلاح خواهد شد.</p>
			</div>
			<p class="np-msg" data-np-msg></p>
		</fieldset>

		<div class="np-grid-2">
			<!-- 4. First name -->
			<div class="np-field" data-field="first_name">
				<label class="np-label" for="np-first">نام <span class="np-req">*</span></label>
				<input id="np-first" name="first_name" type="text" class="np-input" autocomplete="given-name" maxlength="60" required>
				<p class="np-msg" data-np-msg></p>
			</div>
			<!-- 5. Last name -->
			<div class="np-field" data-field="last_name">
				<label class="np-label" for="np-last">نام خانوادگی <span class="np-req">*</span></label>
				<input id="np-last" name="last_name" type="text" class="np-input" autocomplete="family-name" maxlength="60" required>
				<p class="np-msg" data-np-msg></p>
			</div>
		</div>

		<!-- 6. Mobile + overseas -->
		<div class="np-field" data-field="phone">
			<div class="np-label-row">
				<label class="np-label" for="np-phone" data-np-phone-label>شماره موبایل <span class="np-req">*</span></label>
				<label class="np-switch">
					<input type="checkbox" name="is_overseas" value="1" data-np-overseas>
					<span class="np-switch__track" aria-hidden="true"></span>
					<span>هنرجو خارج از کشور هستم</span>
				</label>
			</div>
			<div data-np-phone-wrap>
				<input id="np-phone" name="phone" type="tel" inputmode="numeric" class="np-input" autocomplete="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹" dir="ltr" maxlength="16">
				<p class="np-msg" data-np-msg></p>
			</div>
		</div>

		<!-- 7. Email -->
		<div class="np-field" data-field="email">
			<label class="np-label" for="np-email">ایمیل <span class="np-req" data-np-email-req hidden>*</span><span class="np-opt" data-np-email-opt>(اختیاری)</span></label>
			<input id="np-email" name="email" type="email" class="np-input" autocomplete="email" dir="ltr" maxlength="190" placeholder="name@example.com">
			<p class="np-msg" data-np-msg></p>
		</div>

		<!-- 8. Password -->
		<div class="np-field" data-field="password">
			<label class="np-label" for="np-password">رمز عبور دلخواه برای حساب کاربری <span class="np-req">*</span></label>
			<div class="np-input-wrap">
				<input id="np-password" name="password" type="password" class="np-input np-input--pw" autocomplete="new-password" dir="ltr" maxlength="128" required>
				<button type="button" class="np-pw-toggle" data-np-pw-toggle aria-label="نمایش رمز عبور" aria-pressed="false">
					<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 5C7 5 2.7 8.1 1 12c1.7 3.9 6 7 11 7s9.3-3.1 11-7c-1.7-3.9-6-7-11-7Zm0 11.5A4.5 4.5 0 1 1 12 7.5a4.5 4.5 0 0 1 0 9Zm0-7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5Z"/></svg>
				</button>
			</div>
			<div class="np-strength" data-np-strength data-level="0" aria-live="polite">
				<span class="np-strength__bar"><i></i><i></i><i></i><i></i></span>
				<span class="np-strength__text" data-np-strength-text><?php echo NP_Settings::sms_sends_password() ? 'حداقل ۱۲ کاراکتر، فقط حرف و عدد' : 'حداقل ۱۲ کاراکتر، شامل حرف و عدد'; ?></span>
			</div>
			<p class="np-msg" data-np-msg></p>
		</div>

		<!-- Honeypot (hidden from humans) -->
		<div class="np-hp" aria-hidden="true">
			<label for="np-website">وب‌سایت</label>
			<input id="np-website" name="np_website" type="text" tabindex="-1" autocomplete="off">
		</div>

		<button type="submit" class="np-btn np-btn--primary np-btn--block" data-np-submit>
			<span class="np-btn__label">ثبت و ارسال رسید</span>
			<span class="np-spinner" aria-hidden="true"></span>
		</button>
	</form>

	<section class="np-success" data-np-success hidden tabindex="-1">
		<div class="np-success__icon" aria-hidden="true">
			<svg viewBox="0 0 52 52" width="64" height="64"><circle cx="26" cy="26" r="24" fill="none" stroke="currentColor" stroke-width="2.5"/><path fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M15 27l7 7 15-16"/></svg>
		</div>
		<h3 class="np-success__title">رسید شما ثبت شد</h3>
		<p>رسید شما با موفقیت ثبت شد و برای واحد مالی ارسال گردید.</p>
		<p>پس از بررسی و تأیید پرداخت، اطلاعات نحوه مشاهده دوره و دسترسی به آن از طریق پیامک و ایمیل برای شما ارسال خواهد شد.</p>

		<div class="np-receipt-sum" data-np-summary hidden>
			<div class="np-receipt-sum__head">
				<span>خلاصه اطلاعات ثبت‌شده</span>
				<strong dir="ltr" class="np-mono" data-np-ref></strong>
			</div>
			<div class="np-receipt-sum__body">
				<img class="np-receipt-sum__img" alt="تصویر رسید ارسال‌شده" data-np-sum-img hidden>
				<dl class="np-receipt-sum__list" data-np-sum-list></dl>
			</div>
		</div>
		<div class="np-shot" data-np-shot hidden>
			<span class="np-shot__icon" aria-hidden="true">📸</span>
			<div>
				<strong>از اطلاعات بالا یک اسکرین‌شات بگیرید</strong>
				<span>تا شناسه پیگیری همیشه دم دستتان باشد و اگر سؤالی داشتید، سریع‌تر پیگیری کنیم.</span>
			</div>
		</div>
		<div class="np-success__ref" data-np-ref-plain>شناسه پیگیری: <strong dir="ltr" data-np-ref></strong></div>
		<p class="np-success__warn">لطفاً پیامک‌های خود را، حتی پوشه Spam، بررسی کنید.</p>
	</section>
	<?php endif; ?>
</div>

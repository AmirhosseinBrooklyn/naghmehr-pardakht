<?php
/**
 * Reviewer portal app shell. Variables: $np_actor, $np_logout.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_logo = NP_Mailer::logo_url();
?>
<div class="np-root np-portal" dir="rtl" data-np-portal>
	<header class="np-portal__bar">
		<div class="np-portal__brand">
			<span class="np-portal__mark" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M19 3H5a2 2 0 0 0-2 2v14l4-3h12a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Zm-7 9H7v-2h5v2Zm5-4H7V6h10v2Z"/></svg>
			</span>
			<div>
				<h1 class="np-portal__title">پنل بررسی رسیدها</h1>
				<p class="np-portal__sub"><?php echo esc_html( $np_actor ? $np_actor['label'] : '' ); ?></p>
			</div>
		</div>
		<?php if ( $np_logo ) : ?>
		<a class="np-portal__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $np_logo ); ?>" alt="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>" decoding="async"></a>
		<?php endif; ?>
		<div class="np-portal__end">
		<nav class="np-portal__nav" aria-label="بخش‌های پنل">
			<a href="#np-queue">بررسی‌نشده‌ها <span class="np-count" data-np-queue-count></span></a>
			<a href="#np-archive">بررسی‌شده‌ها و مشتریان</a>
			<a href="#np-stats">آمار</a>
		</nav>
		<a class="np-btn np-btn--ghost np-btn--sm" href="<?php echo esc_url( $np_logout ); ?>">
			<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M10 17l1.4-1.4-2.6-2.6H20v-2H8.8l2.6-2.6L10 7l-5 5 5 5ZM4 5h8V3H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8v-2H4V5Z"/></svg>
			خروج
		</a>
		</div>
	</header>

	<!-- 1. Unreviewed receipts -->
	<section class="np-psec" id="np-queue" aria-labelledby="np-queue-title">
		<div class="np-psec__head">
			<h2 id="np-queue-title">رسیدهای بررسی‌نشده</h2>
			<p>از جدیدترین به قدیمی‌ترین</p>
			<button type="button" class="np-icon-btn" data-np-refresh aria-label="بازخوانی">
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M17.65 6.35A7.95 7.95 0 0 0 12 4a8 8 0 1 0 7.73 10h-2.08A6 6 0 1 1 12 6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35Z"/></svg>
			</button>
		</div>
		<div class="np-qgrid" data-np-queue aria-live="polite"></div>
		<div class="np-pager" data-np-queue-pager></div>
	</section>

	<!-- 2. Reviewed receipts & customers -->
	<section class="np-psec" id="np-archive" aria-labelledby="np-archive-title">
		<div class="np-psec__head">
			<h2 id="np-archive-title">رسیدهای بررسی‌شده و مشتریان</h2>
		</div>
		<div class="np-seg" role="tablist" data-np-seg>
			<button type="button" role="tab" class="is-active" data-view="history" data-status="approved" aria-selected="true">تأییدشده</button>
			<button type="button" role="tab" data-view="history" data-status="rejected" aria-selected="false">ردشده</button>
			<button type="button" role="tab" data-view="history" data-status="" aria-selected="false">همه بررسی‌شده‌ها</button>
			<button type="button" role="tab" data-view="customers" aria-selected="false">مشتریان</button>
		</div>
		<form class="np-filters" data-np-filters>
			<label class="np-filter np-filter--search">
				<span class="screen-reader-text">جستجو</span>
				<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M15.5 14h-.8l-.3-.3A6.5 6.5 0 1 0 14 15.5l.3.3v.8l5 5 1.5-1.5-5-5Zm-6 0a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9Z"/></svg>
				<input type="search" name="search" class="np-input" placeholder="جستجو: نام، موبایل، ایمیل یا شناسه رسید">
			</label>
			<label class="np-filter" data-np-datefilter><span>از تاریخ</span><input type="text" name="date_from" class="np-input" placeholder="۱۴۰۵/۰۱/۰۱" inputmode="numeric" dir="ltr"></label>
			<label class="np-filter" data-np-datefilter><span>تا تاریخ</span><input type="text" name="date_to" class="np-input" placeholder="۱۴۰۵/۱۲/۲۹" inputmode="numeric" dir="ltr"></label>
			<button type="submit" class="np-btn np-btn--primary">اعمال</button>
		</form>
		<div class="np-list" data-np-archive aria-live="polite"></div>
		<div class="np-pager" data-np-archive-pager></div>
	</section>

	<!-- 3. Statistics -->
	<section class="np-psec" id="np-stats" aria-labelledby="np-stats-title">
		<div class="np-psec__head">
			<h2 id="np-stats-title">آمار دریافتی‌ها</h2>
		</div>
		<div class="np-stat-cards" data-np-stat-cards></div>
		<div class="np-stat-grid">
			<div class="np-panel">
				<div class="np-panel__head">
					<h3>مبالغ تأییدشده</h3>
					<div class="np-seg np-seg--sm" data-np-period>
						<button type="button" class="is-active" data-period="daily">روزانه</button>
						<button type="button" data-period="weekly">هفتگی</button>
						<button type="button" data-period="monthly">ماهانه</button>
					</div>
				</div>
				<div class="np-chart" data-np-chart></div>
			</div>
			<div class="np-panel">
				<div class="np-panel__head"><h3>پرفروش‌ترین دوره‌ها</h3></div>
				<div data-np-top></div>
			</div>
		</div>
	</section>

	<!-- Detail / edit drawer -->
	<div class="np-drawer" data-np-drawer hidden>
		<div class="np-drawer__backdrop" data-np-close></div>
		<aside class="np-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="np-drawer-title" tabindex="-1">
			<header class="np-drawer__head">
				<div>
					<h3 id="np-drawer-title" class="np-drawer__title" data-np-d-title></h3>
					<span class="np-badge" data-np-d-status></span>
				</div>
				<button type="button" class="np-icon-btn" data-np-close aria-label="بستن">
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12 19 6.4Z"/></svg>
				</button>
			</header>
			<div class="np-drawer__body" data-np-d-body></div>
			<footer class="np-drawer__foot" data-np-d-actions></footer>
		</aside>
	</div>

	<!-- Image lightbox -->
	<div class="np-viewer" data-np-viewer hidden role="dialog" aria-modal="true" aria-label="تصویر رسید">
		<div class="np-viewer__tools">
			<a class="np-icon-btn" data-np-download href="#" download aria-label="دانلود تصویر" title="دانلود تصویر">
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M5 20h14v-2H5v2Zm7-18-.01 12.17-4.58-4.58L6 11l6 6 6-6-1.41-1.41L13 14.17V2h-1Z"/></svg>
			</a>
			<button type="button" class="np-icon-btn" data-zoom="in" aria-label="بزرگنمایی">+</button>
			<button type="button" class="np-icon-btn" data-zoom="out" aria-label="کوچک‌نمایی">−</button>
			<button type="button" class="np-icon-btn" data-zoom="reset" aria-label="اندازه اصلی">۱:۱</button>
			<button type="button" class="np-icon-btn" data-np-viewer-close aria-label="بستن">✕</button>
		</div>
		<div class="np-viewer__stage" data-np-stage><img alt="تصویر رسید" data-np-viewer-img draggable="false"></div>
	</div>

	<!-- Reject dialog -->
	<div class="np-modal" data-np-reject hidden>
		<div class="np-modal__card" role="dialog" aria-modal="true" aria-labelledby="np-reject-title">
			<h3 id="np-reject-title">رد رسید <span dir="ltr" data-np-reject-uid></span></h3>
			<label class="np-label" for="np-rj-internal">دلیل داخلی (فقط برای واحد مالی)</label>
			<textarea id="np-rj-internal" class="np-input" rows="2" maxlength="1000"></textarea>
			<label class="np-label" for="np-rj-customer">توضیح برای مشتری (در ایمیل و پیامک)</label>
			<textarea id="np-rj-customer" class="np-input" rows="3" maxlength="1000"></textarea>
			<div class="np-modal__actions">
				<button type="button" class="np-btn np-btn--danger" data-np-reject-confirm>تأیید رد رسید</button>
				<button type="button" class="np-btn np-btn--ghost" data-np-reject-cancel>انصراف</button>
			</div>
		</div>
	</div>

	<div class="np-toast" data-np-toast role="status" hidden></div>
</div>

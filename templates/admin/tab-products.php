<?php
/**
 * Product visibility, display overrides and ordering.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="np-a-panel" data-np-selected>
	<div class="np-a-panel__head">
		<h2>دوره‌های فعال در فرم و ترتیب نمایش</h2>
		<span class="np-a-help">با کشیدن یا دکمه‌های بالا و پایین مرتب کنید.</span>
	</div>
	<p class="np-a-help">نام، تصویر و قیمتی که مشتری در فرم می‌بیند. خالی بگذارید تا اطلاعات ووکامرس نمایش داده شود. قیمت نمایشی مبنای محاسبه تخفیف در سفارش هم هست، ولی قیمت محصول در ووکامرس را تغییر نمی‌دهد. دوره‌های با قیمت ۰ با هر مبلغی و بدون تخفیف ثبت می‌شوند. همه تغییرات با دکمه «ذخیره همه تغییرات» در پایین این بخش یک‌جا ذخیره می‌شوند.</p>
	<div class="np-a-row np-a-row--full">
		<label class="np-a-check"><input type="checkbox" data-np-hide-prices <?php checked( (int) NP_Settings::get( 'hide_prices', 0 ), 1 ); ?>> قیمت هیچ دوره‌ای در فرم ثبت رسید نمایش داده نشود</label>
		<p class="np-a-help">برای همه دوره‌ها. قیمت حتی در کد صفحه هم نمی‌آید، ولی سفارش و تخفیف همچنان با قیمت واقعی ثبت می‌شوند.</p>
	</div>
	<ol class="np-a-sortable" data-np-sel-list><li class="np-a-empty">در حال بارگذاری…</li></ol>
	<div class="np-a-savebar" data-np-courses-bar>
		<span class="np-a-result" data-np-courses-msg role="status" aria-live="polite">همه تغییرات ذخیره شده است.</span>
		<button type="button" class="np-btn np-btn--primary" data-np-courses-save disabled>ذخیره همه تغییرات</button>
	</div>
</section>

<section class="np-a-panel" data-np-products>
	<h2>همه محصولات</h2>
	<p class="np-a-help">محصولات ساده و منتشرشده ووکامرس (محصولات متغیر پشتیبانی نمی‌شوند). روشن کردن یک محصول فقط آن را به فرم ثبت رسید اضافه می‌کند و به خود محصول در ووکامرس دست نمی‌زند.</p>
	<div class="np-a-toolbar">
		<input type="search" class="np-a-input" data-np-p-search placeholder="جستجوی نام محصول…">
		<select class="np-a-input" data-np-p-filter>
			<option value="all">همه محصولات</option>
			<option value="enabled">فقط فعال در فرم</option>
			<option value="disabled">فقط غیرفعال</option>
		</select>
		<span class="np-a-spacer"></span>
		<button type="button" class="np-btn np-btn--primary np-btn--sm" data-np-bulk="1" disabled>فعال کردن انتخاب‌شده‌ها</button>
		<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-bulk="0" disabled>غیرفعال کردن انتخاب‌شده‌ها</button>
	</div>
	<div class="np-a-scroll">
		<table class="np-a-table np-a-table--stack">
			<thead><tr><th class="np-a-cb"><input type="checkbox" data-np-p-all aria-label="انتخاب همه"></th><th>محصول</th><th>قیمت ووکامرس</th><th>نمایش در فرم</th></tr></thead>
			<tbody data-np-p-rows><tr><td colspan="4">در حال بارگذاری…</td></tr></tbody>
		</table>
	</div>
	<div class="np-pager" data-np-p-pager></div>
</section>

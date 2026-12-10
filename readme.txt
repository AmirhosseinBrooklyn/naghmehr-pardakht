=== Naghmeh Pardakht (نغمه‌پرداخت) ===
Contributors: brklyn
Author: بروکلین (Brooklyn)
Author URI: https://brklyn.ir
Tags: woocommerce, card to card, receipt, kavenegar, persian
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

ثبت رسید کارت‌به‌کارت، بررسی توسط واحد مالی و ساخت خودکار حساب مشتری و سفارش ووکامرس.

== Description ==

Card-to-card receipt submission for Iranian WooCommerce stores: customers send a receipt photo from a clean standalone page, financial staff approve or reject it from a protected portal, and approval creates the customer account and a paid order.

* Standalone customer page with a bank-card design (16 themes), secure receipt upload and Persian validation.
* Reviewer portal with its own login, receipt cards, customers view and statistics.
* Approval creates or matches the customer and a paid WooCommerce order with real line-item discounts (HPOS compatible).
* Kavenegar Verify Lookup SMS, Telegram notifications and HTML emails.
* Private rejection links, image optimisation (WebP), audit log, privacy export and erase.
* Updates from GitHub releases.

طراحی شده با 🧡 توسط <a href="https://brklyn.ir">بروکلین</a>

== Installation ==

1. Upload the ZIP via Plugins → Add New → Upload Plugin and activate (WooCommerce must be active).
2. Go to Tools → نغمه‌پرداخت and set the bank account, courses, SMS and Telegram.
3. Copy the customer link from «فرم و نگهداری» and send it to customers.
4. Set a username and password for the reviewer link under «پنل بررسی».

On Nginx, deny direct access to the receipts folder (see README.md) or define NP_RECEIPTS_DIR outside the web root.

== Changelog ==

= 1.0.0 =
* First public release.

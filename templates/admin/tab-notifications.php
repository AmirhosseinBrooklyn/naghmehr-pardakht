<?php
/**
 * Notification delivery log.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_status = isset( $_GET['nstatus'] ) ? sanitize_key( $_GET['nstatus'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$np_page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
$np_rows   = NP_Admin::notification_log( $np_page, $np_status );
$np_stats  = NP_Admin::log_stats();
$np_chan   = array( 'sms' => 'پیامک', 'email' => 'ایمیل', 'telegram' => 'تلگرام' );
$np_ev     = array( 'submitted' => 'ثبت رسید', 'approved' => 'تأیید', 'rejected' => 'رد', 'test' => 'تست', 'test_approved' => 'تست تأیید', 'test_rejected' => 'تست رد' );
$np_st     = array( 'sent' => 'ارسال شد', 'failed' => 'ناموفق', 'skipped' => 'ارسال نشد' );
?>
<div class="np-a-cards np-a-cards--3">
	<div class="np-a-card np-a-card--total"><div class="np-a-card__label">تعداد رکوردها</div><div class="np-a-card__value"><?php echo esc_html( NP_Validator::to_persian_digits( number_format( $np_stats['rows'] ) ) ); ?></div></div>
	<div class="np-a-card np-a-card--orders"><div class="np-a-card__label">حجم کل گزارش‌ها</div><div class="np-a-card__value" dir="ltr"><?php echo esc_html( size_format( $np_stats['size'], 1 ) ); ?></div></div>
	<div class="np-a-card np-a-card--pending"><div class="np-a-card__label">حذف خودکار</div><div class="np-a-card__value"><?php echo esc_html( NP_Validator::to_persian_digits( $np_stats['retention'] ) ); ?> روز</div><div class="np-a-card__sub">قابل تغییر در «فرم و نگهداری»</div></div>
</div>

<section class="np-a-panel">
	<div class="np-a-panel__head">
		<h2>گزارش ارسال اعلان‌ها</h2>
		<button type="button" class="np-btn np-btn--danger-ghost np-btn--sm" data-np-clear-logs <?php disabled( 0, $np_stats['rows'] ); ?>>حذف همه گزارش‌ها</button>
	</div>
	<p class="np-a-help">هر پیامک، ایمیل و پیام تلگرام اینجا ثبت می‌شود. پیام ناموفق را از پنل بررسی (جزئیات رسید، بخش اعلان‌ها) دوباره بفرستید؛ این کار سفارش تکراری نمی‌سازد. پاک کردن گزارش‌ها روی رسیدها و سفارش‌ها اثری ندارد.</p>
	<div class="np-a-filterbar">
		<?php foreach ( array( '' => 'همه', 'failed' => 'ناموفق', 'sent' => 'موفق', 'skipped' => 'ارسال‌نشده' ) as $k => $l ) : ?>
			<a class="np-btn np-btn--sm <?php echo $np_status === $k ? 'np-btn--primary' : 'np-btn--ghost'; ?>" href="<?php echo esc_url( add_query_arg( 'nstatus', $k, NP_Admin::tab_url( 'notifications' ) ) ); ?>"><?php echo esc_html( $l ); ?></a>
		<?php endforeach; ?>
	</div>
	<div class="np-a-scroll">
		<table class="np-a-table np-a-table--stack np-a-table--log">
			<thead><tr><th>زمان</th><th>رسید</th><th>کانال</th><th>رویداد</th><th>گیرنده</th><th>وضعیت</th><th>جزئیات</th></tr></thead>
			<tbody>
			<?php if ( ! $np_rows ) : ?>
				<tr><td colspan="7" class="np-a-empty">رکوردی وجود ندارد.</td></tr>
			<?php endif; ?>
			<?php foreach ( $np_rows as $n ) : ?>
				<tr>
					<td data-label="زمان"><?php echo esc_html( NP_Format::jdate( $n['updated_at'] ) ); ?></td>
					<td data-label="رسید"><span dir="ltr"><?php echo esc_html( $n['receipt_uid'] ? $n['receipt_uid'] : '-' ); ?></span></td>
					<td data-label="کانال"><?php echo esc_html( $np_chan[ $n['channel'] ] ?? $n['channel'] ); ?></td>
					<td data-label="رویداد"><?php echo esc_html( $np_ev[ $n['event'] ] ?? $n['event'] ); ?></td>
					<td data-label="گیرنده" class="np-a-break"><span dir="ltr"><?php echo esc_html( $n['recipient'] ); ?></span></td>
					<td data-label="وضعیت"><span class="np-badge np-badge--<?php echo esc_attr( 'sent' === $n['status'] ? 'approved' : ( 'failed' === $n['status'] ? 'rejected' : 'pending' ) ); ?>"><?php echo esc_html( $np_st[ $n['status'] ] ?? $n['status'] ); ?></span></td>
					<td data-label="جزئیات" class="np-a-help np-a-break"><?php echo esc_html( trim( ( $n['error_code'] ? '[' . $n['error_code'] . '] ' : '' ) . $n['error_message'] . ( $n['provider_message_id'] ? ' | شناسه پیام: ' . $n['provider_message_id'] : '' ) ) ); ?> <?php echo (int) $n['attempts'] > 1 ? esc_html( '(' . $n['attempts'] . ' تلاش)' ) : ''; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<div class="np-pager">
		<?php if ( $np_page > 1 ) : ?><a class="np-btn np-btn--ghost np-btn--sm" href="<?php echo esc_url( add_query_arg( array( 'paged' => $np_page - 1, 'nstatus' => $np_status ), NP_Admin::tab_url( 'notifications' ) ) ); ?>">قبلی</a><?php endif; ?>
		<?php if ( count( $np_rows ) === 30 ) : ?><a class="np-btn np-btn--ghost np-btn--sm" href="<?php echo esc_url( add_query_arg( array( 'paged' => $np_page + 1, 'nstatus' => $np_status ), NP_Admin::tab_url( 'notifications' ) ) ); ?>">بعدی</a><?php endif; ?>
	</div>
</section>

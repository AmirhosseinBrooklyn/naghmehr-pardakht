<?php
/**
 * Transactions list with guarded permanent deletion.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
$np_search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$np_status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
$np_page   = max( 1, absint( $_GET['paged'] ?? 1 ) );
// phpcs:enable
$np_res    = NP_Repository::search(
	array(
		'search' => $np_search,
		'status' => $np_status,
	),
	$np_page,
	20
);
$np_pages  = max( 1, (int) ceil( $np_res['total'] / 20 ) );
$np_can    = (bool) NP_Settings::get( 'hard_delete_enabled' );
$np_fa     = array( 'NP_Validator', 'to_persian_digits' );
?>
<form method="get" class="np-a-filters np-a-filters--tx">
	<input type="hidden" name="page" value="<?php echo esc_attr( NP_Admin::PAGE ); ?>">
	<input type="hidden" name="tab" value="transactions">
	<label class="np-a-filters__wide"><span>جستجو</span><input class="np-a-input" type="search" name="q" value="<?php echo esc_attr( $np_search ); ?>" placeholder="شناسه رسید، نام، موبایل یا ایمیل"></label>
	<label><span>وضعیت</span>
		<select class="np-a-input" name="status">
			<option value="">همه</option>
			<?php foreach ( NP_Format::status_labels() as $k => $l ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $np_status, $k ); ?>><?php echo esc_html( $l ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<button class="np-btn np-btn--primary np-btn--sm" type="submit">جستجو</button>
</form>

<?php if ( ! $np_can ) : ?>
	<div class="np-alert np-alert--info">حذف دائمی تراکنش غیرفعال است. برای فعال کردن، به <a href="<?php echo esc_url( NP_Admin::tab_url( 'general' ) ); ?>">فرم و نگهداری ← حذف دائمی تراکنش‌ها</a> بروید.</div>
<?php endif; ?>

<section class="np-a-panel">
	<h2><?php echo esc_html( call_user_func( $np_fa, number_format( $np_res['total'] ) ) ); ?> تراکنش</h2>
	<?php if ( ! $np_res['rows'] ) : ?>
		<div class="np-a-empty">تراکنشی پیدا نشد.</div>
	<?php else : ?>
	<div class="np-a-scroll">
		<table class="np-a-table np-a-table--stack">
			<thead><tr><th>شناسه</th><th>مشتری</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ ثبت</th><th>سفارش</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $np_res['rows'] as $np_r ) : ?>
				<tr>
					<td data-label="شناسه"><span class="np-mono" dir="ltr"><?php echo esc_html( $np_r['receipt_uid'] ); ?></span></td>
					<td data-label="مشتری"><span class="np-cellv"><strong><?php echo esc_html( trim( $np_r['first_name'] . ' ' . $np_r['last_name'] ) ); ?></strong><small dir="ltr"><?php echo esc_html( $np_r['phone'] ? NP_Validator::to_persian_digits( $np_r['phone'] ) : $np_r['email'] ); ?></small></span></td>
					<td data-label="مبلغ" class="np-num"><?php echo esc_html( NP_Format::toman( $np_r['amount_toman'] ) ); ?></td>
					<td data-label="وضعیت"><span class="np-badge np-badge--<?php echo esc_attr( $np_r['status'] ); ?>"><?php echo esc_html( NP_Format::status_label( $np_r['status'] ) ); ?></span></td>
					<td data-label="تاریخ ثبت"><?php echo esc_html( NP_Format::jdate( $np_r['submitted_at'] ) ); ?></td>
					<td data-label="سفارش">
						<?php if ( $np_r['order_id'] && function_exists( 'wc_get_order' ) && ( $np_o = wc_get_order( (int) $np_r['order_id'] ) ) ) : // phpcs:ignore ?>
							<a href="<?php echo esc_url( $np_o->get_edit_order_url() ); ?>" dir="ltr">#<?php echo esc_html( $np_o->get_order_number() ); ?></a>
						<?php else : ?>
							-
						<?php endif; ?>
					</td>
					<td class="np-a-actions-cell">
						<a class="np-btn np-btn--ghost np-btn--xs" href="<?php echo esc_url( NP_Settings::portal_url( $np_r['receipt_uid'] ) ); ?>" target="_blank" rel="noopener">مشاهده</a>
						<?php if ( $np_can ) : ?>
							<button type="button" class="np-btn np-btn--danger-ghost np-btn--xs" data-np-hard-delete="<?php echo esc_attr( $np_r['id'] ); ?>" data-uid="<?php echo esc_attr( $np_r['receipt_uid'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'np_hard_delete_' . $np_r['id'] ) ); ?>" data-order="<?php echo esc_attr( $np_r['order_id'] ? '1' : '' ); ?>">حذف دائمی</button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php if ( $np_pages > 1 ) : ?>
	<nav class="np-a-pager" aria-label="صفحه‌بندی">
		<?php
		$np_base = add_query_arg( array( 'q' => $np_search, 'status' => $np_status ), NP_Admin::tab_url( 'transactions' ) );
		if ( $np_page > 1 ) {
			echo '<a class="np-btn np-btn--ghost np-btn--sm" href="' . esc_url( add_query_arg( 'paged', $np_page - 1, $np_base ) ) . '">قبلی</a>';
		}
		echo '<span>' . esc_html( call_user_func( $np_fa, 'صفحه ' . $np_page . ' از ' . $np_pages ) ) . '</span>';
		if ( $np_page < $np_pages ) {
			echo '<a class="np-btn np-btn--ghost np-btn--sm" href="' . esc_url( add_query_arg( 'paged', $np_page + 1, $np_base ) ) . '">بعدی</a>';
		}
		?>
	</nav>
	<?php endif; ?>
	<?php endif; ?>
</section>

<?php if ( $np_can ) : ?>
<dialog class="np-a-dialog" data-np-delete-dialog aria-labelledby="np-del-title">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="np_hard_delete">
		<input type="hidden" name="receipt_id" value="">
		<input type="hidden" name="_wpnonce" value="">
		<?php wp_referer_field(); ?>
		<h2 id="np-del-title">حذف دائمی رسید <span dir="ltr" data-np-del-uid></span></h2>
		<div class="np-alert np-alert--error">
			این کار <strong>قابل بازگشت نیست</strong>. رسید، اقلام، تصویر، لینک رد، سوابق بررسی و گزارش اعلان‌های این تراکنش برای همیشه پاک می‌شوند.
			<span data-np-del-order hidden><br>سفارش ووکامرس مربوط حذف نمی‌شود؛ فقط ارتباط آن با این رسید برداشته و یک یادداشت به سفارش اضافه می‌شود.</span>
		</div>
		<label class="np-a-dialog__field"><span>برای تأیید، شناسه رسید را وارد کنید</span><input class="np-a-input" name="confirm_uid" dir="ltr" autocomplete="off" required data-np-del-input></label>
		<label class="np-a-check"><input type="checkbox" name="confirm_irreversible" value="1" required data-np-del-check> می‌دانم این کار قابل بازگشت نیست.</label>
		<div class="np-a-dialog__actions">
			<button type="submit" class="np-btn np-btn--danger" data-np-del-submit disabled>حذف دائمی</button>
			<button type="button" class="np-btn np-btn--ghost" data-np-del-cancel>انصراف</button>
		</div>
	</form>
</dialog>
<?php endif; ?>

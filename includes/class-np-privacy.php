<?php
/**
 * WordPress privacy tools integration (personal data export / erasure).
 *
 * Erasure: receipts that produced a financial record (approved) are retained for
 * accounting, as permitted by the privacy API ("items_retained"); their images are
 * deleted. Pending/rejected receipts are anonymised and their images deleted.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Privacy {

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['naghmehr-pardakht'] = array(
			'exporter_friendly_name' => 'رسیدهای پرداخت (نغمه‌پرداخت)',
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['naghmehr-pardakht'] = array(
			'eraser_friendly_name' => 'رسیدهای پرداخت (نغمه‌پرداخت)',
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	private static function receipts_for( $email ) {
		global $wpdb;
		$t     = NP_Installer::tables();
		$user  = get_user_by( 'email', $email );
		$uid   = $user ? (int) $user->ID : -1;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['receipts']} WHERE email = %s OR user_id = %d LIMIT 500", $email, $uid ), ARRAY_A ); // phpcs:ignore
	}

	public static function export( $email, $page = 1 ) {
		$data = array();
		foreach ( self::receipts_for( $email ) as $r ) {
			$data[] = array(
				'group_id'    => 'np-receipts',
				'group_label' => 'رسیدهای پرداخت',
				'item_id'     => 'np-receipt-' . $r['id'],
				'data'        => array(
					array( 'name' => 'شناسه رسید', 'value' => $r['receipt_uid'] ),
					array( 'name' => 'نام', 'value' => $r['first_name'] . ' ' . $r['last_name'] ),
					array( 'name' => 'موبایل', 'value' => $r['phone'] ),
					array( 'name' => 'ایمیل', 'value' => $r['email'] ),
					array( 'name' => 'مبلغ (تومان)', 'value' => $r['amount_toman'] ),
					array( 'name' => 'وضعیت', 'value' => NP_Format::status_label( $r['status'] ) ),
					array( 'name' => 'تاریخ ثبت', 'value' => NP_Format::jdate( $r['submitted_at'] ) ),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	public static function erase( $email, $page = 1 ) {
		$removed  = false;
		$retained = false;
		$messages = array();
		foreach ( self::receipts_for( $email ) as $r ) {
			if ( $r['image_path'] ) {
				NP_Storage::delete( $r['image_path'] );
			}
			if ( 'approved' === $r['status'] ) {
				NP_Repository::update( $r['id'], array( 'image_path' => null, 'image_deleted_at' => NP_Format::now_utc(), 'password_hash' => null, 'password_enc' => null ) );
				$retained   = true;
				$messages[] = sprintf( 'رسید %s به دلیل الزامات حسابداری نگهداری شد (تصویر حذف شد).', $r['receipt_uid'] );
				continue;
			}
			if ( 'processing' === $r['status'] ) {
				$retained = true;
				continue;
			}
			NP_Repository::update(
				$r['id'],
				array(
					'first_name'       => 'حذف‌شده',
					'last_name'        => 'حذف‌شده',
					'phone'            => '',
					'email'            => '',
					'password_hash'    => null,
					'password_enc'     => null,
					'image_path'       => null,
					'image_deleted_at' => NP_Format::now_utc(),
					'ip_hash'          => '',
					'status'           => 'pending' === $r['status'] || 'needs_review' === $r['status'] ? 'rejected' : $r['status'],
					'reject_reason_internal' => 'pending' === $r['status'] || 'needs_review' === $r['status'] ? 'حذف داده به درخواست حریم خصوصی' : $r['reject_reason_internal'],
				)
			);
			NP_Repository::audit( $r['id'], 'privacy_erased', null, null, 'داده‌های شخصی رسید طبق درخواست حریم خصوصی حذف شد.' );
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	public static function policy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'نغمه‌پرداخت',
				'<p>هنگام ثبت رسید پرداخت، نام، نام خانوادگی، شماره موبایل، ایمیل، مبلغ واریزی، دوره‌های انتخابی و تصویر رسید شما ذخیره می‌شود تا واحد مالی پرداخت را بررسی کند. تصویر رسید پس از دوره نگهداری تعیین‌شده به‌صورت خودکار حذف می‌شود. سوابق مالی سفارش‌ها برای الزامات حسابداری نگهداری می‌شوند.</p>'
			);
		}
	}
}

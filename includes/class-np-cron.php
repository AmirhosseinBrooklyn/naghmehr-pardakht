<?php
/**
 * Scheduled maintenance: receipt image retention.
 *
 * Only image files are removed. Receipt rows, audit logs, users and WooCommerce orders
 * are never touched by this job.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Cron {

	const BATCH = 200;

	/**
	 * @return int number of images deleted
	 */
	public static function run() {
		global $wpdb;
		$t       = NP_Installer::tables();
		$days    = max( 1, (int) NP_Settings::get( 'retention_days', 90 ) );
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$status  = NP_Settings::get( 'retention_undecided' ) ? '' : " AND status IN ('approved','rejected')";
		$deleted = 0;

		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, image_path FROM {$t['receipts']} WHERE image_path IS NOT NULL AND image_deleted_at IS NULL AND submitted_at < %s{$status} ORDER BY id ASC LIMIT %d", // phpcs:ignore
					$cutoff,
					self::BATCH
				),
				ARRAY_A
			);
			foreach ( $rows as $row ) {
				if ( NP_Storage::delete( $row['image_path'] ) ) {
					NP_Repository::update(
						$row['id'],
						array(
							'image_path'       => null,
							'image_deleted_at' => NP_Format::now_utc(),
						)
					);
					NP_Repository::audit( $row['id'], 'image_purged', null, null, sprintf( 'تصویر رسید پس از %d روز طبق سیاست نگهداری حذف شد.', $days ) );
					$deleted++;
				}
			}
		} while ( count( $rows ) === self::BATCH && $deleted < 5000 );

		self::purge_secrets();
		self::purge_logs();
		NP_Reject_Link::purge_expired();
		return $deleted;
	}

	/** Wipe encrypted customer passwords NP_Crypto::RETENTION_DAYS after a decision. */
	public static function purge_secrets() {
		global $wpdb;
		$t = NP_Installer::tables();
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t['receipts']} SET password_enc = NULL, password_hash = NULL WHERE password_enc IS NOT NULL AND status IN ('approved','rejected') AND decided_at < %s", // phpcs:ignore
				gmdate( 'Y-m-d H:i:s', time() - NP_Crypto::RETENTION_DAYS * DAY_IN_SECONDS )
			)
		);
	}

	/** Delete notification log rows older than the configured retention (default 90 days). */
	public static function purge_logs() {
		global $wpdb;
		$t    = NP_Installer::tables();
		$days = max( 7, (int) NP_Settings::get( 'log_retention_days', 90 ) );
		return (int) $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$t['notifications']} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) // phpcs:ignore
		);
	}
}

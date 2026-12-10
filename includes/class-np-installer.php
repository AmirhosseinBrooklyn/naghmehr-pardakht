<?php
/**
 * Activation, deactivation, database schema and migrations.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Installer {

	const CRON_HOOK = 'np_daily_maintenance';

	public static function activate( $network_wide = false ) {
		self::install_tables();
		self::add_roles();
		NP_Storage::choose_location();
		NP_Storage::ensure_protected_dir();
		self::create_pages();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
		if ( false === get_option( NP_Settings::OPTION, false ) ) {
			add_option( NP_Settings::OPTION, NP_Settings::defaults(), '', true );
		}
		update_option( 'np_db_version', NP_DB_VERSION, true );
		NP_Standalone::add_rewrite();
		NP_Portal_Gate::add_rewrite();
		NP_Reject_Link::add_rewrite();
		flush_rewrite_rules( false );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		flush_rewrite_rules( false );
	}

	/**
	 * Options read on every request should be autoloaded (one query for all of them instead
	 * of one each). Older installs stored them with autoload off; fix once, from wp-admin.
	 */
	public static function fix_autoload() {
		$all  = wp_load_alloptions();
		$need = array();
		foreach ( array( NP_Settings::OPTION, 'np_db_version' ) as $o ) {
			if ( ! isset( $all[ $o ] ) && false !== get_option( $o, false ) ) {
				$need[ $o ] = true;
			}
		}
		if ( $need && function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( $need );
		}
	}

	/** Run schema migrations when the stored version is older than the code. */
	public static function maybe_upgrade() {
		$from = (string) get_option( 'np_db_version' );
		if ( $from !== NP_DB_VERSION ) {
			self::install_tables();
			self::add_roles();
			if ( $from && version_compare( $from, '1.1.0', '<' ) ) {
				self::migrate_110();
			}
			if ( $from && version_compare( $from, '1.2.0', '<' ) ) {
				self::migrate_120();
			}
			update_option( 'np_db_version', NP_DB_VERSION, true );
			update_option( 'np_flush_rewrite', 1, false );
		}
	}

	/** 1.0.x → 1.1.0 settings migration. */
	private static function migrate_110() {
		$s = get_option( NP_Settings::OPTION, array() );
		if ( ! is_array( $s ) ) {
			return;
		}
		if ( isset( $s['font_family'] ) && ! isset( $s['font_body'] ) ) {
			$s['font_body']    = $s['font_family'];
			$s['font_heading'] = $s['font_family'];
		}
		// The standalone page no longer loads the theme's head assets by default (lighter, no theme CSS side effects).
		$s['standalone_theme_styles'] = 0;
		if ( isset( $s['course_access_text'] ) && $s['course_access_text'] === wp_strip_all_tags( $s['course_access_text'] ) ) {
			$s['course_access_text'] = '<p>' . nl2br( esc_html( $s['course_access_text'] ) ) . '</p>';
		}
		update_option( NP_Settings::OPTION, $s, true );
		NP_Settings::flush_cache();
	}

	/**
	 * 1.1.x → 1.2.0:
	 *  - SMS rejection tokens no longer carry free text: «reject_reason» becomes the
	 *    rejection-link code (Kavenegar templates must not contain free-text values).
	 *  - «Hide price» moves from a per-course flag to one global setting. If any course
	 *    hid its price, prices stay hidden for all courses (never reveal a hidden price).
	 */
	private static function migrate_120() {
		$s = get_option( NP_Settings::OPTION, array() );
		if ( ! is_array( $s ) ) {
			return;
		}
		foreach ( array( 'kavenegar_tokens_reject', 'kavenegar_tokens_approve' ) as $k ) {
			if ( isset( $s[ $k ] ) && is_array( $s[ $k ] ) ) {
				foreach ( $s[ $k ] as $tn => $src ) {
					if ( 'reject_reason' === $src ) {
						$s[ $k ][ $tn ] = 'kavenegar_tokens_reject' === $k ? 'reject_code' : '';
					}
				}
			}
		}
		$hide = 0;
		if ( isset( $s['product_overrides'] ) && is_array( $s['product_overrides'] ) ) {
			foreach ( $s['product_overrides'] as $pid => $o ) {
				if ( is_array( $o ) && ! empty( $o['hide_price'] ) ) {
					$hide = 1;
				}
				if ( is_array( $o ) ) {
					unset( $s['product_overrides'][ $pid ]['hide_price'] );
				}
			}
		}
		if ( ! isset( $s['hide_prices'] ) ) {
			$s['hide_prices'] = $hide;
		}
		update_option( NP_Settings::OPTION, $s, true );
		NP_Settings::flush_cache();
	}

	public static function tables() {
		global $wpdb;
		return array(
			'receipts'      => $wpdb->prefix . 'np_receipts',
			'items'         => $wpdb->prefix . 'np_receipt_items',
			'audit'         => $wpdb->prefix . 'np_audit_log',
			'notifications' => $wpdb->prefix . 'np_notifications',
		);
	}

	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$t       = self::tables();

		$sql = array();

		$sql[] = "CREATE TABLE {$t['receipts']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  receipt_uid varchar(20) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  phone varchar(15) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  is_overseas tinyint(1) NOT NULL DEFAULT 0,
  amount_toman bigint(20) unsigned NOT NULL DEFAULT 0,
  password_hash varchar(255) DEFAULT NULL,
  password_enc text,
  image_path varchar(255) DEFAULT NULL,
  image_mime varchar(30) DEFAULT NULL,
  image_bytes int(10) unsigned DEFAULT NULL,
  image_orig_bytes int(10) unsigned DEFAULT NULL,
  image_deleted_at datetime DEFAULT NULL,
  submitted_at datetime NOT NULL,
  reviewer_id bigint(20) unsigned DEFAULT NULL,
  reviewer_label varchar(100) NOT NULL DEFAULT '',
  decided_at datetime DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  account_created tinyint(1) NOT NULL DEFAULT 0,
  order_id bigint(20) unsigned DEFAULT NULL,
  reject_reason_internal text,
  reject_reason_customer text,
  reject_token_hash char(64) DEFAULT NULL,
  reject_token_enc text,
  reject_link_expires datetime DEFAULT NULL,
  flag_reason text,
  lock_token varchar(40) DEFAULT NULL,
  locked_at datetime DEFAULT NULL,
  ip_hash varchar(64) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY receipt_uid (receipt_uid),
  KEY status_submitted (status,submitted_at),
  KEY submitted_at (submitted_at),
  KEY phone (phone),
  KEY email (email),
  KEY reviewer_id (reviewer_id),
  KEY order_id (order_id),
  KEY user_id (user_id),
  KEY image_cleanup (image_deleted_at,submitted_at),
  KEY reject_token_hash (reject_token_hash),
  KEY reject_link_expires (reject_link_expires)
) $charset;";

		$sql[] = "CREATE TABLE {$t['items']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  receipt_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  product_name varchar(255) NOT NULL DEFAULT '',
  price_toman bigint(20) unsigned NOT NULL DEFAULT 0,
  allocated_toman bigint(20) unsigned NOT NULL DEFAULT 0,
  sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY receipt_id (receipt_id),
  KEY product_id (product_id)
) $charset;";

		$sql[] = "CREATE TABLE {$t['audit']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  receipt_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(40) NOT NULL,
  actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  actor_label varchar(100) NOT NULL DEFAULT '',
  before_data longtext,
  after_data longtext,
  note text,
  order_id bigint(20) unsigned DEFAULT NULL,
  ip_hash varchar(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY receipt_id (receipt_id),
  KEY action (action),
  KEY actor_id (actor_id),
  KEY created_at (created_at)
) $charset;";

		$sql[] = "CREATE TABLE {$t['notifications']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  receipt_id bigint(20) unsigned NOT NULL DEFAULT 0,
  channel varchar(20) NOT NULL,
  event varchar(30) NOT NULL,
  recipient varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL,
  provider_message_id varchar(64) DEFAULT NULL,
  provider_status varchar(64) DEFAULT NULL,
  error_code varchar(30) DEFAULT NULL,
  error_message text,
  attempts smallint(5) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY receipt_channel (receipt_id,channel,event),
  KEY status (status)
) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	public static function add_roles() {
		if ( ! get_role( NP_ROLE_REVIEWER ) ) {
			add_role(
				NP_ROLE_REVIEWER,
				'بررسی‌کننده رسید (نغمه‌پرداخت)',
				array(
					'read'        => true,
					NP_CAP_REVIEW => true,
				)
			);
		}
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( NP_CAP_REVIEW ) ) {
			$admin->add_cap( NP_CAP_REVIEW );
		}
	}

	/**
	 * Create the reviewer portal page once. The customer form is served on its own
	 * standalone URL (NP_Standalone) and needs no page; the shortcode remains available.
	 */
	public static function create_pages() {
		$pages = array(
			'portal_page_id' => array( 'پنل بررسی رسیدها', '[naghmeh_pardakht_portal]', 'receipt-review' ),
		);
		$settings = get_option( NP_Settings::OPTION, NP_Settings::defaults() );
		$changed  = false;
		foreach ( $pages as $key => $page ) {
			$existing = ! empty( $settings[ $key ] ) ? get_post( (int) $settings[ $key ] ) : null;
			if ( $existing && 'trash' !== $existing->post_status ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_title'     => $page[0],
					'post_content'   => $page[1],
					'post_name'      => $page[2],
					'post_status'    => 'publish',
					'post_type'      => 'page',
					'comment_status' => 'closed',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				$settings[ $key ] = (int) $id;
				$changed          = true;
			}
		}
		if ( $changed ) {
			update_option( NP_Settings::OPTION, $settings, true );
		}
	}
}

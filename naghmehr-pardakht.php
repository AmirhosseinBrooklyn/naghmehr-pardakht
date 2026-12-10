<?php
/**
 * Plugin Name:       نغمه‌پرداخت (Naghmeh Pardakht)
 * Plugin URI:        https://github.com/AmirhosseinBrooklyn/naghmehr-pardakht
 * Description:       ثبت رسید کارت‌به‌کارت، بررسی و تأیید توسط واحد مالی، ساخت خودکار حساب کاربری و سفارش ووکامرس، با اعلان پیامکی (کاوه‌نگار)، ایمیلی و تلگرامی.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            بروکلین (Brooklyn)
 * Author URI:        https://brklyn.ir
 * Update URI:        https://github.com/AmirhosseinBrooklyn/naghmehr-pardakht
 * Text Domain:       naghmehr-pardakht
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

define( 'NP_VERSION', '1.0.0' );
define( 'NP_DB_VERSION', '1.2.0' ); // Schema revision, independent of the plugin version.
define( 'NP_FILE', __FILE__ );
define( 'NP_DIR', plugin_dir_path( __FILE__ ) );
define( 'NP_URL', plugin_dir_url( __FILE__ ) );
define( 'NP_SLUG', 'naghmehr-pardakht' );
define( 'NP_CAP_REVIEW', 'np_review_receipts' );
define( 'NP_ROLE_REVIEWER', 'np_receipt_reviewer' );

require_once NP_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, array( 'NP_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NP_Installer', 'deactivate' ) );

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'NP_Plugin', 'instance' ), 20 );

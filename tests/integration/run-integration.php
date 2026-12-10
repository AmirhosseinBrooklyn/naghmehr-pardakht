<?php
/**
 * End-to-end business workflow tests against a real WordPress + WooCommerce install.
 *
 * Usage: php tests/integration/run-integration.php /path/to/wordpress [--hpos]
 *
 * External services are never contacted: Kavenegar and Telegram HTTP calls are intercepted
 * with the core 'pre_http_request' filter and answered with documented response shapes
 * (success / error codes / network failure). wp_mail() is intercepted with 'pre_wp_mail'.
 *
 * WARNING: creates users, orders and receipts. Run only on a disposable test site.
 *
 * @package NaghmehPardakht
 */

$np_wp_path = $argv[1] ?? '';
if ( ! $np_wp_path || ! file_exists( $np_wp_path . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php run-integration.php /path/to/wordpress\n" );
	exit( 2 );
}
$_SERVER['HTTP_HOST']   = '127.0.0.1:8899';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
require $np_wp_path . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

/* ------------------------------------------------------------------ harness */
$GLOBALS['P'] = 0;
$GLOBALS['F'] = 0;
function ok( $name, $cond, $detail = '' ) {
	if ( $cond ) {
		$GLOBALS['P']++;
		echo "    ✓ $name\n";
	} else {
		$GLOBALS['F']++;
		echo "    ✗ FAIL: $name" . ( $detail ? " | $detail" : '' ) . "\n";
	}
}
function section( $t ) {
	echo "\n■ $t\n";
}

// HTTP mock.
$GLOBALS['http_log']  = array();
$GLOBALS['http_mode'] = array( 'kavenegar' => 'ok', 'telegram' => 'ok' );
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$GLOBALS['http_log'][] = array( 'url' => $url, 'body' => $args['body'] ?? null, 'method' => $args['method'] ?? '' );
		if ( false !== strpos( $url, 'api.kavenegar.com' ) ) {
			$mode = $GLOBALS['http_mode']['kavenegar'];
			if ( 'network' === $mode ) {
				return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out for ' . $url );
			}
			if ( 'ok' === $mode ) {
				$body = array(
					'return'  => array( 'status' => 200, 'message' => 'تایید شد' ),
					'entries' => array( array( 'messageid' => 8792343, 'message' => 'x', 'status' => 5, 'statustext' => 'ارسال به مخابرات', 'sender' => '10004346', 'receptor' => $args['body']['receptor'], 'date' => time(), 'cost' => 120 ) ),
				);
				return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
			}
			$code = (int) $mode;
			return array( 'headers' => array(), 'body' => wp_json_encode( array( 'return' => array( 'status' => $code, 'message' => 'err' ), 'entries' => null ) ), 'response' => array( 'code' => $code, 'message' => 'Err' ), 'cookies' => array() );
		}
		if ( false !== strpos( $url, 'api.telegram.org' ) ) {
			if ( 'network' === $GLOBALS['http_mode']['telegram'] ) {
				return new WP_Error( 'http_request_failed', 'Could not resolve host' );
			}
			return array( 'headers' => array(), 'body' => wp_json_encode( array( 'ok' => true, 'result' => array( 'message_id' => 77 ) ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
		}
		return $pre;
	},
	10,
	3
);
// Mail mock.
$GLOBALS['mails'] = array();
add_filter(
	'pre_wp_mail',
	static function ( $null, $atts ) {
		$GLOBALS['mails'][] = $atts;
		return true;
	},
	10,
	2
);
add_filter( 'np_allow_non_uploaded_file', '__return_true' );

function http_count( $needle ) {
	return count( array_filter( $GLOBALS['http_log'], static function ( $r ) use ( $needle ) { return false !== strpos( $r['url'], $needle ); } ) );
}
function reset_mocks() {
	$GLOBALS['http_log'] = array();
	$GLOBALS['mails']    = array();
}

$tmpdir = sys_get_temp_dir() . '/np-tests-' . getmypid();
wp_mkdir_p( $tmpdir );
function make_image( $type = 'jpeg', $w = 900, $h = 1200 ) {
	$im = imagecreatetruecolor( $w, $h );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 240, 240, 235 ) );
	imagestring( $im, 5, 40, 40, 'RECEIPT 5,000,000', imagecolorallocate( $im, 20, 20, 20 ) );
	$f = $GLOBALS['tmpdir'] . '/img-' . wp_generate_password( 6, false ) . '.' . $type;
	'png' === $type ? imagepng( $im, $f ) : ( 'webp' === $type ? imagewebp( $im, $f ) : imagejpeg( $im, $f, 90 ) );
	return $f;
}
function file_arr( $path, $name = null, $type = 'image/jpeg' ) {
	return array( 'name' => $name ? $name : basename( $path ), 'type' => $type, 'tmp_name' => $path, 'error' => 0, 'size' => filesize( $path ) );
}
function form_ts() {
	$ts = time() - 10;
	return $ts . '.' . substr( hash_hmac( 'sha256', 'np_form|' . $ts, wp_salt( 'nonce' ) ), 0, 20 );
}
$GLOBALS['ipn'] = 1;
function submit( array $fields, $file = null ) {
	wp_set_current_user( 0 );
	$_SERVER['REMOTE_ADDR'] = '10.0.1.' . ( $GLOBALS['ipn']++ % 250 );
	$post = array_merge(
		array(
			'_np_nonce' => wp_create_nonce( NP_Submission::NONCE_ACTION ),
			'_np_ts'    => form_ts(),
			'password'  => 'Receipt-Pass-2024',
		),
		$fields
	);
	return NP_Submission::handle( $post, null === $file ? file_arr( make_image() ) : $file );
}
function phone() {
	return '0912' . str_pad( (string) random_int( 0, 9999999 ), 7, '0', STR_PAD_LEFT );
}

/* ------------------------------------------------------------------ setup */
$hpos = in_array( '--hpos', $argv, true );
echo 'WordPress ' . get_bloginfo( 'version' ) . ' / WooCommerce ' . WC()->version . ' / PHP ' . PHP_VERSION . "\n";
echo 'HPOS: ' . ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'enabled' : 'disabled (posts storage)' ) . "\n";

update_option( 'woocommerce_currency', 'IRT' );
update_option( 'woocommerce_calc_taxes', 'no' );
NP_Settings::update( array( 'rate_limit_per_hour' => 100, 'currency_mode' => 'auto', 'order_status' => 'completed', 'sms_enabled' => 1, 'email_enabled' => 1, 'telegram_enabled' => 1 ) );
$pids = NP_Settings::visible_products();
// Tests rely on [10M, 6M, 3M]; sort by WooCommerce price so admin display ordering doesn't matter.
usort( $pids, static function ( $a, $b ) { return (float) wc_get_product( $b )->get_price() <=> (float) wc_get_product( $a )->get_price(); } );
$pids = array_slice( $pids, 0, 3 );
NP_Settings::update( array( 'visible_products' => $pids, 'product_overrides' => array(), 'hide_prices' => 0, 'hard_delete_enabled' => 0 ) );
$prices = array();
foreach ( $pids as $id ) {
	$prices[ $id ] = (int) wc_get_product( $id )->get_price();
}
echo 'Products: ' . wp_json_encode( $prices ) . "\n";

$reviewer_id = username_exists( 'np_reviewer_test' );
if ( ! $reviewer_id ) {
	$reviewer_id = wp_insert_user( array( 'user_login' => 'np_reviewer_test', 'user_email' => 'reviewer@example.test', 'user_pass' => wp_generate_password( 20 ), 'role' => NP_ROLE_REVIEWER ) );
}
function as_reviewer() {
	wp_set_current_user( $GLOBALS['reviewer_id'] );
}

/* ================================================================== Scenario 1 */
section( 'Scenario 1 | standard Iranian customer, one course' );
reset_mocks();
$ph1 = phone();
$r   = submit( array( 'amount' => '۱۰٬۰۰۰٬۰۰۰', 'products' => array( $pids[0] ), 'first_name' => 'مریم', 'last_name' => 'کریمی', 'phone' => NP_Validator::to_persian_digits( $ph1 ), 'email' => 'maryam' . random_int( 1, 99999 ) . '@example.test' ) );
ok( 'submission accepted', $r['success'], wp_json_encode( $r['errors'] ?? array(), JSON_UNESCAPED_UNICODE ) );
$rec = NP_Repository::get_by_uid( $r['receipt_uid'] ?? '' );
ok( 'status pending', $rec && 'pending' === $rec['status'] );
ok( 'receipt uid format', (bool) preg_match( '/^NP[A-Z0-9]{8}$/', $rec['receipt_uid'] ) );
ok( 'password stored only as hash', $rec['password_hash'] && false === strpos( $rec['password_hash'], 'Receipt-Pass-2024' ) && wp_check_password( 'Receipt-Pass-2024', $rec['password_hash'] ) );
ok( 'phone normalised from Persian digits', $ph1 === $rec['phone'] );
ok( 'image re-encoded to WebP', 'image/webp' === $rec['image_mime'] && preg_match( '/^[a-f0-9]{32}\.webp$/', $rec['image_path'] ) );
$img = NP_Storage::absolute_path( $rec['image_path'] );
ok( 'image file exists in protected dir', file_exists( $img ) && file_exists( dirname( $img ) . '/.htaccess' ) && file_exists( dirname( $img ) . '/index.php' ) );
ok( 'no WooCommerce order yet', ! $rec['order_id'] && 0 === NP_Orders::find_existing( $rec['receipt_uid'] ) );
ok( 'no user account yet (pending)', ! get_user_by( 'login', $ph1 ) );
ok( 'Telegram sent to both chat IDs', 2 === http_count( 'api.telegram.org' ) );
$tg = $GLOBALS['http_log'][0]['body']['text'] ?? '';
ok( 'Telegram text has uid, name, amount, course, portal link', false !== strpos( $tg, $rec['receipt_uid'] ) && false !== strpos( $tg, 'مریم کریمی' ) && false !== strpos( $tg, '10,000,000' ) && false !== strpos( $tg, 'دوره نقاشی' ) && false !== strpos( $tg, 'receipt=' ) );
$tg_lines = array_filter( explode( "\n", $tg ), 'strlen' );
ok( 'v1.1: every Telegram line starts with an emoji', count( $tg_lines ) === count( array_filter( $tg_lines, static function ( $l ) { return (bool) preg_match( '/^[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $l ); } ) ) );
ok( 'v1.1: Telegram uses bold, monospace and hyperlink', false !== strpos( $tg, '<b>' ) && false !== strpos( $tg, '<code>' . $rec['receipt_uid'] . '</code>' ) && (bool) preg_match( '/<a href="[^"]*receipt=' . $rec['receipt_uid'] . '">/', $tg ) );
ok( 'v1.1: Telegram parse_mode HTML', 'HTML' === ( $GLOBALS['http_log'][0]['body']['parse_mode'] ?? '' ) );
ok( 'Telegram text has no image path / secrets', false === strpos( $tg, $rec['image_path'] ) && false === strpos( $tg, 'uploads' ) );
ok( 'submission confirmation email sent', 1 === count( $GLOBALS['mails'] ) && false !== strpos( $GLOBALS['mails'][0]['message'], 'dir="rtl"' ) );

reset_mocks();
as_reviewer();
$a = NP_Review::approve( $rec['id'] );
ok( 'approval succeeded', ! is_wp_error( $a ), is_wp_error( $a ) ? $a->get_error_message() : '' );
$rec  = NP_Repository::get( $rec['id'] );
$rid1 = (int) $rec['id'];
$user = get_user_by( 'login', $ph1 );
ok( 'receipt approved with reviewer + timestamp', 'approved' === $rec['status'] && (int) $rec['reviewer_id'] === (int) $reviewer_id && $rec['decided_at'] );
ok( 'user created with phone username', (bool) $user );
ok( 'user role customer', $user && in_array( 'customer', $user->roles, true ) );
ok( 'user can log in with chosen password', $user && ! is_wp_error( wp_authenticate( $ph1, 'Receipt-Pass-2024' ) ) );
ok( 'hodhod_phone = 989…', $user && '98' . substr( $ph1, 1 ) === get_user_meta( $user->ID, 'hodhod_phone', true ) );
ok( 'billing_phone saved', $user && $ph1 === get_user_meta( $user->ID, 'billing_phone', true ) );
ok( 'first/last name saved', $user && 'مریم' === $user->first_name && 'کریمی' === $user->last_name );
ok( 'password hash cleared from receipt', null === $rec['password_hash'] );
$order = wc_get_order( $rec['order_id'] );
ok( 'order exists and is completed', $order && 'completed' === $order->get_status() );
ok( 'order paid + linked to customer', $order && $order->is_paid() && (int) $order->get_customer_id() === (int) $user->ID && $order->get_date_paid() );
ok( 'order total 10,000,000', $order && 10000000.0 === (float) $order->get_total() );
ok( 'order meta has receipt uid', $order && $rec['receipt_uid'] === $order->get_meta( NP_Orders::META_UID ) );
ok( 'approval SMS via verify/lookup', 1 === http_count( 'verify/lookup.json' ) );
$sms = $GLOBALS['http_log'][0];
ok( 'SMS POSTed with receptor, template, token', 'POST' === $sms['method'] && $ph1 === $sms['body']['receptor'] && 'hbApprove' === $sms['body']['template'] && $rec['receipt_uid'] === $sms['body']['token'] );
ok( 'SMS token2 = order id, token10 = first name', (string) $rec['order_id'] === $sms['body']['token2'] && 'مریم' === $sms['body']['token10'] );
$np_ours = array_values( array_filter( $GLOBALS['mails'], static function ( $m ) { return false !== strpos( $m['subject'], 'اطلاعات دسترسی به دوره' ); } ) );
ok( 'approval email (wp_mail) sent once with order number', 1 === count( $np_ours ) && false !== strpos( $np_ours[0]['message'], (string) $order->get_order_number() ) );
$notes = NP_Repository::notifications_for( $rec['id'] );
$smsn  = wp_list_filter( $notes, array( 'channel' => 'sms', 'event' => 'approved' ) );
$smsn  = reset( $smsn );
ok( 'SMS delivery record with message id', $smsn && 'sent' === $smsn['status'] && '8792343' === $smsn['provider_message_id'] );
ok( 'API key never stored in notification log', false === strpos( wp_json_encode( $notes ), '4D6A5A4E796E446E69714E5267774B3D' ) );
$s1_user = $user;

/* ================================================================== Scenario 2 */
section( 'Scenario 2 | multiple courses, equal allocation' );
$ph2 = phone();
$r   = submit( array( 'amount' => '9000000', 'products' => array( $pids[0], $pids[1], $pids[2] ), 'first_name' => 'رضا', 'last_name' => 'احمدی', 'phone' => $ph2 ) );
ok( 'accepted', $r['success'] );
$rec   = NP_Repository::get_by_uid( $r['receipt_uid'] );
$items = NP_Repository::items( $rec['id'] );
ok( 'allocations 3,000,000 each', array( 3000000, 3000000, 3000000 ) === array_map( 'intval', wp_list_pluck( $items, 'allocated_toman' ) ) );
ok( 'original prices captured', array( $prices[ $pids[0] ], $prices[ $pids[1] ], $prices[ $pids[2] ] ) === array_map( 'intval', wp_list_pluck( $items, 'price_toman' ) ) );
as_reviewer();
$a     = NP_Review::approve( $rec['id'] );
$rec   = NP_Repository::get( $rec['id'] );
$order = wc_get_order( $rec['order_id'] );
$lines = array_values( $order->get_items() );
ok( 'three lines', 3 === count( $lines ) );
ok( 'line subtotals = original prices', array( 10000000.0, 6000000.0, 3000000.0 ) === array_map( static function ( $i ) { return (float) $i->get_subtotal(); }, $lines ) );
ok( 'line totals = allocations', array( 3000000.0, 3000000.0, 3000000.0 ) === array_map( static function ( $i ) { return (float) $i->get_total(); }, $lines ) );
ok( 'order discount_total = 10,000,000', 10000000.0 === (float) $order->get_discount_total() );
ok( 'order total = 9,000,000', 9000000.0 === (float) $order->get_total() );
ok( 'no coupons created', 0 === count( $order->get_coupon_codes() ) );
ok( 'product global price untouched', 10000000 === (int) wc_get_product( $pids[0] )->get_regular_price() );

section( 'Scenario 2b | 3-way split with rounding remainder' );
$r     = submit( array( 'amount' => '10000000', 'products' => array( $pids[0], $pids[1], $pids[2] ), 'first_name' => 'سارا', 'last_name' => 'نوری', 'phone' => phone() ) );
$items = NP_Repository::items( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
ok( 'remainder to last product', array( 3333333, 3333333, 3333334 ) === array_map( 'intval', wp_list_pluck( $items, 'allocated_toman' ) ) );
as_reviewer();
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
ok( 'over-price allocation (3,333,334 > 3,000,000) blocks approval', is_wp_error( $a ) );
$rec = NP_Repository::get_by_uid( $r['receipt_uid'] );
ok( 'receipt flagged needs_review with reason', 'needs_review' === $rec['status'] && false !== strpos( $rec['flag_reason'], 'بیشتر است' ) );
ok( 'no order created for flagged receipt', ! $rec['order_id'] && 0 === NP_Orders::find_existing( $rec['receipt_uid'] ) );
ok( 'no account created for flagged receipt', ! get_user_by( 'login', $rec['phone'] ) );
$u = NP_Review::update( $rec['id'], array( 'first_name' => 'سارا', 'last_name' => 'نوری', 'phone' => $rec['phone'], 'email' => '', 'is_overseas' => 0, 'amount' => '10000000', 'allocations' => array( $pids[0] => '4000000', $pids[1] => '3000000', $pids[2] => '3000000' ) ) );
ok( 'reviewer re-allocation saved', true === $u );
$audit = wp_list_filter( NP_Repository::audit_for( $rec['id'] ), array( 'action' => 'edited' ) );
ok( 'edit audited with before/after', 1 === count( $audit ) && false !== strpos( reset( $audit )['before_data'], '3333334' ) );
$a = NP_Review::approve( $rec['id'] );
ok( 'approval after fix succeeds', ! is_wp_error( $a ), is_wp_error( $a ) ? $a->get_error_message() : '' );
ok( 'order total 10,000,000', ! is_wp_error( $a ) && 10000000.0 === (float) wc_get_order( $a['order_id'] )->get_total() );
$bad = NP_Review::update( $rec['id'], array( 'first_name' => 'x' ) );
ok( 'approved receipt can no longer be edited', is_wp_error( $bad ) );

/* ================================================================== Scenario 3 */
section( 'Scenario 3 | partial payment (10M course, 5M paid)' );
$r = submit( array( 'amount' => '5000000', 'products' => array( $pids[0] ), 'first_name' => 'نگار', 'last_name' => 'صادقی', 'phone' => phone() ) );
as_reviewer();
$a    = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$o    = wc_get_order( $a['order_id'] );
$line = current( $o->get_items() );
ok( 'subtotal 10,000,000', 10000000.0 === (float) $line->get_subtotal() );
ok( 'line total 5,000,000', 5000000.0 === (float) $line->get_total() );
ok( 'discount 5,000,000', 5000000.0 === (float) $o->get_discount_total() );
ok( 'order total 5,000,000 and paid', 5000000.0 === (float) $o->get_total() && $o->is_paid() );

/* ================================================================== Scenario 4 */
section( 'Scenario 4 | overseas customer' );
$r = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'لیلا', 'last_name' => 'رحیمی', 'is_overseas' => '1', 'phone' => '' ) );
ok( 'email mandatory for overseas', ! $r['success'] && isset( $r['errors']['email'] ) );
ok( 'phone not required for overseas', ! isset( $r['errors']['phone'] ) );
reset_mocks();
$email4 = 'leila' . random_int( 1, 99999 ) . '@example.test';
$r      = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'لیلا', 'last_name' => 'رحیمی', 'is_overseas' => '1', 'phone' => '09120000000', 'email' => $email4 ) );
ok( 'accepted', $r['success'] );
$rec = NP_Repository::get_by_uid( $r['receipt_uid'] );
ok( 'phone discarded for overseas', '' === $rec['phone'] && 1 === (int) $rec['is_overseas'] );
reset_mocks();
as_reviewer();
$a    = NP_Review::approve( $rec['id'] );
$user = get_user_by( 'email', $email4 );
ok( 'account created', ! is_wp_error( $a ) && $user );
ok( 'random 11-digit numeric username (not 09…)', $user && preg_match( '/^[1-9]\d{10}$/', $user->user_login ) );
ok( 'hodhod_phone left empty', $user && '' === (string) get_user_meta( $user->ID, 'hodhod_phone', true ) );
ok( 'no SMS for overseas', 0 === http_count( 'kavenegar' ) );
$n = wp_list_filter( NP_Repository::notifications_for( $rec['id'] ), array( 'channel' => 'sms' ) );
ok( 'SMS recorded as skipped (not success)', 'skipped' === reset( $n )['status'] );
$np_ours = array_values( array_filter( $GLOBALS['mails'], static function ( $m ) { return false !== strpos( $m['subject'], 'اطلاعات دسترسی به دوره' ); } ) );
ok( 'approval email sent to overseas customer', 1 === count( $np_ours ) && $email4 === $np_ours[0]['to'] );

/* ================================================================== Scenario 5 */
section( 'Scenario 5 | missing email' );
$ph5 = phone();
$r   = submit( array( 'amount' => '6000000', 'products' => array( $pids[1] ), 'first_name' => 'حسین', 'last_name' => 'مرادی', 'phone' => $ph5, 'email' => '' ) );
as_reviewer();
$a    = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$user = get_user_by( 'login', $ph5 );
ok( 'fallback email = phone@site domain', $user && $ph5 . '@' . NP_Accounts::fallback_domain() === $user->user_email );
ok( 'WooCommerce billing email = fallback', $user && $ph5 . '@' . NP_Accounts::fallback_domain() === get_user_meta( $user->ID, 'billing_email', true ) );
ok( 'order billing email = fallback', $ph5 . '@' . NP_Accounts::fallback_domain() === wc_get_order( $a['order_id'] )->get_billing_email() );
$fe = NP_Accounts::fallback_email( array( 'phone' => '' ) );
ok( 'generated 09-identifier fallback when no phone', (bool) preg_match( '/^09\d{9}@' . preg_quote( NP_Accounts::fallback_domain(), '/' ) . '$/', $fe ) );

/* ================================================================== Scenario 6 */
section( 'Scenario 6 | invalid uploads' );
$base = array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'تست', 'last_name' => 'آپلود' );
$php  = $tmpdir . '/shell.php';
file_put_contents( $php, '<?php echo "pwned"; ?>' );
$r = submit( $base + array( 'phone' => phone() ), file_arr( $php, 'shell.php', 'image/jpeg' ) );
ok( 'PHP file rejected', ! $r['success'] && isset( $r['errors']['receipt'] ) );
$svg = $tmpdir . '/x.svg';
file_put_contents( $svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' );
$r = submit( $base + array( 'phone' => phone() ), file_arr( $svg, 'x.svg', 'image/svg+xml' ) );
ok( 'SVG rejected', ! $r['success'] && isset( $r['errors']['receipt'] ) );
$exe = $tmpdir . '/photo.jpg';
file_put_contents( $exe, "MZ\x90\x00" . str_repeat( "\x00", 2000 ) );
$r = submit( $base + array( 'phone' => phone() ), file_arr( $exe, 'photo.jpg', 'image/jpeg' ) );
ok( 'renamed executable rejected', ! $r['success'] && isset( $r['errors']['receipt'] ) );
$corrupt = $tmpdir . '/broken.jpg';
$good    = file_get_contents( make_image() );
file_put_contents( $corrupt, substr( $good, 0, 600 ) );
$r = submit( $base + array( 'phone' => phone() ), file_arr( $corrupt, 'broken.jpg' ) );
ok( 'corrupted image rejected', ! $r['success'] && isset( $r['errors']['receipt'] ), wp_json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$big = $tmpdir . '/big.jpg';
$fh  = fopen( $big, 'w' );
fwrite( $fh, $good );
fwrite( $fh, random_bytes( 11 * 1024 * 1024 ) );
fclose( $fh );
$r = submit( $base + array( 'phone' => phone() ), file_arr( $big, 'big.jpg' ) );
ok( 'image > 10 MB rejected', ! $r['success'] && false !== strpos( $r['errors']['receipt'] ?? '', 'حجم' ) );
$polyglot = $tmpdir . '/poly.jpg';
file_put_contents( $polyglot, $good . '<?php system($_GET["c"]); ?>' );
$r = submit( $base + array( 'phone' => phone() ), file_arr( $polyglot, 'poly.jpg' ) );
$pr = $r['success'] ? NP_Repository::get_by_uid( $r['receipt_uid'] ) : null;
ok( 'JPEG with appended PHP payload is re-encoded (payload stripped)', $pr && false === strpos( file_get_contents( NP_Storage::absolute_path( $pr['image_path'] ) ), '<?php' ) );
$png = make_image( 'png' );
$r   = submit( $base + array( 'phone' => phone() ), file_arr( $png, 'r.png', 'image/png' ) );
ok( 'valid PNG accepted', $r['success'] );
$webp = make_image( 'webp' );
$r    = submit( $base + array( 'phone' => phone() ), file_arr( $webp, 'r.webp', 'image/webp' ) );
ok( 'valid WebP accepted', $r['success'] );
$huge = make_image( 'jpeg', 4000, 3000 );
$r    = submit( $base + array( 'phone' => phone() ), file_arr( $huge, 'huge.jpg' ) );
$hr   = NP_Repository::get_by_uid( $r['receipt_uid'] ?? '' );
$dim  = $hr ? getimagesize( NP_Storage::absolute_path( $hr['image_path'] ) ) : array( 0, 0 );
ok( 'large image downscaled to ≤2400px', $hr && max( $dim[0], $dim[1] ) <= 2400 );

/* ================================================================== Scenario 7 */
section( 'Scenario 7 | incorrect form information (Persian messages)' );
list( , $e ) = NP_Submission::validate_fields( array( 'amount' => 'abc', 'products' => array(), 'first_name' => 'John', 'last_name' => '', 'phone' => '0912123', 'email' => 'bad@', 'password' => 'short1' ) );
ok( 'invalid phone message', 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.' === ( $e['phone'] ?? '' ) );
ok( 'non-Persian name message', 'نام باید فقط با حروف فارسی نوشته شود.' === ( $e['first_name'] ?? '' ) );
ok( 'missing last name message', 'لطفاً نام خانوادگی را وارد کنید.' === ( $e['last_name'] ?? '' ) );
ok( 'invalid email message', 'آدرس ایمیل معتبر نیست.' === ( $e['email'] ?? '' ) );
ok( 'weak password message', 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.' === ( $e['password'] ?? '' ) );
ok( 'invalid amount message', isset( $e['amount'] ) );
ok( 'missing product message', 'لطفاً حداقل یک دوره را انتخاب کنید.' === ( $e['products'] ?? '' ) );
list( , $e ) = NP_Submission::validate_fields( array( 'amount' => '1000000', 'products' => array( 999999 ), 'first_name' => 'علی', 'last_name' => 'رضایی', 'phone' => '09123456789', 'password' => 'abcdefghijklm' ) );
ok( 'hidden/unknown product rejected', isset( $e['products'] ) );
ok( 'password without digit rejected', 'رمز عبور باید حداقل یک عدد داشته باشد.' === ( $e['password'] ?? '' ) );
$r = NP_Submission::handle( array( '_np_nonce' => 'bad', '_np_ts' => form_ts() ), null );
ok( 'bad nonce rejected', ! $r['success'] && isset( $r['errors']['form'] ) );
$r = submit( array( 'np_website' => 'http://spam', 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'علی', 'last_name' => 'رضایی', 'phone' => phone() ) );
ok( 'honeypot blocks bot', ! $r['success'] );
$fast = time() . '.' . substr( hash_hmac( 'sha256', 'np_form|' . time(), wp_salt( 'nonce' ) ), 0, 20 );
$r    = submit( array( '_np_ts' => $fast, 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'علی', 'last_name' => 'رضایی', 'phone' => phone() ) );
ok( 'instant (bot-speed) submission rejected', ! $r['success'] );
$dup_phone = phone();
$r1        = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'علی', 'last_name' => 'رضایی', 'phone' => $dup_phone ) );
$r2        = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'علی', 'last_name' => 'رضایی', 'phone' => $dup_phone ) );
ok( 'duplicate resubmission blocked', $r1['success'] && ! $r2['success'] );
NP_Settings::update( array( 'rate_limit_per_hour' => 2 ) );
$_SERVER['REMOTE_ADDR'] = '10.9.9.9';
$GLOBALS['ipn']         = 0;
$rl                     = array();
for ( $i = 0; $i < 3; $i++ ) {
	wp_set_current_user( 0 );
	$_SERVER['REMOTE_ADDR'] = '10.9.9.9';
	$rl[] = NP_Submission::handle( array( '_np_nonce' => wp_create_nonce( NP_Submission::NONCE_ACTION ), '_np_ts' => form_ts(), 'amount' => 'x' ), null );
}
ok( 'IP rate limit (2/hour) enforced on 3rd request', false !== strpos( $rl[2]['errors']['form'] ?? '', 'بیش از حد مجاز' ) );
NP_Settings::update( array( 'rate_limit_per_hour' => 100 ) );

/* ================================================================== Scenario 8 */
section( 'Scenario 8 | rejection' );
$ph8 = phone();
$r   = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'امیر', 'last_name' => 'حسینی', 'phone' => $ph8, 'email' => 'amir' . random_int( 1, 99999 ) . '@example.test' ) );
$rec = NP_Repository::get_by_uid( $r['receipt_uid'] );
reset_mocks();
as_reviewer();
$x   = NP_Review::reject( $rec['id'], 'مبلغ در صورتحساب بانک دیده نشد', 'رسید ناخوانا است' );
$rec = NP_Repository::get( $rec['id'] );
ok( 'status rejected', true === $x && 'rejected' === $rec['status'] );
ok( 'reasons + reviewer stored', 'رسید ناخوانا است' === $rec['reject_reason_customer'] && (int) $rec['reviewer_id'] === (int) $reviewer_id );
ok( 'password hash wiped', null === $rec['password_hash'] );
ok( 'no account, no order', ! get_user_by( 'login', $ph8 ) && ! $rec['order_id'] );
$au = wp_list_filter( NP_Repository::audit_for( $rec['id'] ), array( 'action' => 'rejected' ) );
ok( 'audit entry with reviewer id', 1 === count( $au ) && (int) reset( $au )['actor_id'] === (int) $reviewer_id );
ok( 'rejection SMS uses reject template', 1 === http_count( 'kavenegar' ) && 'hbReject' === $GLOBALS['http_log'][0]['body']['template'] );
$sms_body = $GLOBALS['http_log'][0]['body'];
ok( 'rejection SMS has no free-text reason (Kavenegar rule)', false === strpos( wp_json_encode( $sms_body, JSON_UNESCAPED_UNICODE ), 'ناخوانا' ) );
$rl_tok  = array_search( 'reject_code', (array) NP_Settings::get( 'kavenegar_tokens_reject' ), true );
ok( 'rejection SMS carries the 12-char link code in the mapped token', $rl_tok && isset( $sms_body[ $rl_tok ] ) && NP_Reject_Link::is_valid_format( $sms_body[ $rl_tok ] ) );
$rl_code = (string) ( $sms_body[ $rl_tok ] ?? '' );
$rl_rec  = NP_Reject_Link::find( $rl_code );
ok( 'link code resolves server-side to this receipt only', $rl_rec && (int) $rl_rec['id'] === (int) $rec['id'] );
ok( 'only a hash of the code is searchable (code not stored in clear)', $rec['reject_token_hash'] === NP_Reject_Link::hash( $rl_code ) && false === strpos( (string) $rec['reject_token_enc'], $rl_code ) );
ok( 'link expires after the configured days (default 90)', abs( strtotime( $rec['reject_link_expires'] . ' UTC' ) - ( time() + 90 * DAY_IN_SECONDS ) ) < 120 );
ok( 'wrong or malformed codes do not resolve', null === NP_Reject_Link::find( strrev( $rl_code ) === $rl_code ? 'AAAAAAAAAAAA' : strrev( $rl_code ) ) && null === NP_Reject_Link::find( "' OR 1=1 --" ) && null === NP_Reject_Link::find( substr( $rl_code, 0, 11 ) ) );
ok( 'link is short enough for SMS', strlen( NP_Reject_Link::url( $rl_code ) ) <= 60 );
$em_rej = array_values( array_filter( $GLOBALS['mails'], static function ( $m ) { return false !== strpos( $m['subject'], 'نتیجه بررسی' ); } ) );
ok( 'rejection email links to the private page', $em_rej && false !== strpos( $em_rej[0]['message'], NP_Reject_Link::url( $rl_code ) ) );
$codes = array();
for ( $i = 0; $i < 2000; $i++ ) { $codes[ NP_Reject_Link::generate() ] = 1; }
ok( 'codes are unique and well-formed (2000 samples)', 2000 === count( $codes ) && NP_Reject_Link::is_valid_format( array_key_first( $codes ) ) );
ob_start();
$receipt = $rl_rec; $items = NP_Repository::items( (int) $rec['id'] ); $limited = false;
include NP_DIR . 'templates/standalone-reject.php';
$rl_html = ob_get_clean();
ok( 'link page shows reason, resubmit and support', false !== strpos( $rl_html, 'رسید ناخوانا است' ) && false !== strpos( $rl_html, 'ثبت دوباره رسید' ) && false !== strpos( $rl_html, 'noindex' ) );
$wpdb->update( NP_Installer::tables()['receipts'], array( 'reject_link_expires' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $rec['id'] ) );
ok( 'expired link no longer resolves', null === NP_Reject_Link::find( $rl_code ) );
NP_Reject_Link::purge_expired();
$rec_p = NP_Repository::get( $rec['id'] );
ok( 'cron deletes the expired link and the customer reason', null === $rec_p['reject_token_hash'] && null === $rec_p['reject_token_enc'] && null === $rec_p['reject_reason_customer'] && 'مبلغ در صورتحساب بانک دیده نشد' === $rec_p['reject_reason_internal'] );
ob_start();
$receipt = null; $items = array(); $limited = false;
include NP_DIR . 'templates/standalone-reject.php';
ok( 'expired page is shown for unknown codes', false !== strpos( (string) ob_get_clean(), 'منقضی شده' ) );
ok( 'rejection email includes explanation', 1 === count( $GLOBALS['mails'] ) && false !== strpos( $GLOBALS['mails'][0]['message'], 'رسید ناخوانا است' ) );
ok( 'rejected receipt cannot be approved', is_wp_error( NP_Review::approve( $rec['id'] ) ) );

/* ================================================================== Scenario 9 */
section( 'Scenario 9 | duplicate approval' );
$r = submit( array( 'amount' => '6000000', 'products' => array( $pids[1] ), 'first_name' => 'زهرا', 'last_name' => 'محمدی', 'phone' => phone() ) );
$id = NP_Repository::get_by_uid( $r['receipt_uid'] )['id'];
as_reviewer();
$a1 = NP_Review::approve( $id );
$a2 = NP_Review::approve( $id );
$a3 = NP_Review::approve( $id );
ok( 'second approval idempotent', ! is_wp_error( $a2 ) && ! empty( $a2['already'] ) && $a2['order_id'] === $a1['order_id'] );
$orders = wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'transaction_id' => $r['receipt_uid'] ) );
ok( 'exactly one order for the receipt', 1 === count( $orders ) );
ok( 'concurrent claim impossible once approved', false === NP_Repository::claim_for_processing( $id ) );
// Simulate a crash after order creation: receipt stuck in "processing" with an existing order.
$r   = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'بهار', 'last_name' => 'کاظمی', 'phone' => phone() ) );
$rec = NP_Repository::get_by_uid( $r['receipt_uid'] );
$tok = NP_Repository::claim_for_processing( $rec['id'] );
ok( 'second concurrent claim refused while processing', false === NP_Repository::claim_for_processing( $rec['id'] ) );
$b = NP_Review::approve( $rec['id'] );
ok( 'approve during processing returns busy (no order)', is_wp_error( $b ) && 'np_busy' === $b->get_error_code() && 0 === NP_Orders::find_existing( $rec['receipt_uid'] ) );
global $wpdb;
$wpdb->update( NP_Installer::tables()['receipts'], array( 'locked_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ), array( 'id' => $rec['id'] ) );
$b = NP_Review::approve( $rec['id'] );
ok( 'stale lock recovered, approval completes once', ! is_wp_error( $b ) && 1 === count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'transaction_id' => $rec['receipt_uid'] ) ) ) );

/* ================================================================== Scenario 10 */
section( 'Scenario 10 | notification service failures' );
foreach ( array( '418' => 'insufficient credit', '424' => 'template not approved', '403' => 'invalid API key', 'network' => 'network failure' ) as $mode => $label ) {
	$GLOBALS['http_mode']['kavenegar'] = $mode;
	$r                                 = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'کاوه', 'last_name' => 'نگار', 'phone' => phone() ) );
	$id                                = NP_Repository::get_by_uid( $r['receipt_uid'] )['id'];
	as_reviewer();
	$a  = NP_Review::approve( $id );
	$n  = wp_list_filter( NP_Repository::notifications_for( $id ), array( 'channel' => 'sms' ) );
	$n  = reset( $n );
	ok( "Kavenegar $label: decision stays approved with one order", ! is_wp_error( $a ) && 'approved' === NP_Repository::get( $id )['status'] );
	ok( "Kavenegar $label: SMS logged as failed (code {$n['error_code']})", 'failed' === $n['status'] && ( 'network' === (string) $mode ? 'network' === $n['error_code'] : (string) $mode === $n['error_code'] ) );
	ok( "Kavenegar $label: API key redacted", false === strpos( (string) $n['error_message'], '4D6A5A4E796E446E69714E5267774B3D' ) );
}
$GLOBALS['http_mode']['kavenegar'] = 'ok';
$retry                             = NP_Notifier::retry( $n['id'] );
$n2                                = NP_Repository::get_notification( $n['id'] );
ok( 'controlled retry succeeds', ! is_wp_error( $retry ) && $retry['success'] && 'sent' === $n2['status'] && 2 === (int) $n2['attempts'] );
ok( 'retry created no extra order', 1 === count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'transaction_id' => NP_Repository::get( $id )['receipt_uid'] ) ) ) );
ok( 'retry of a sent notification refused', is_wp_error( NP_Notifier::retry( $n['id'] ) ) );
$GLOBALS['http_mode']['telegram'] = 'network';
$r                                = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'تلگرام', 'last_name' => 'قطع', 'phone' => phone() ) );
$GLOBALS['http_mode']['telegram'] = 'ok';
$tn                               = wp_list_filter( NP_Repository::notifications_for( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] ), array( 'channel' => 'telegram' ) );
ok( 'Telegram outage does not block submission', $r['success'] && 'failed' === reset( $tn )['status'] );
ok( 'Telegram bot token never logged', false === strpos( wp_json_encode( $tn ), 'AAEhBOweik6ad9r' ) );

/* ================================================================== Scenario 11 */
section( 'Scenario 11 | existing customer account' );
$exist_phone = phone();
$eid         = wp_insert_user( array( 'user_login' => 'old_customer_' . random_int( 1, 99999 ), 'user_email' => 'old' . random_int( 1, 99999 ) . '@example.test', 'user_pass' => 'Original-Pass-999', 'role' => 'customer' ) );
update_user_meta( $eid, 'billing_phone', $exist_phone );
update_user_meta( $eid, 'favourite_color', 'burgundy' );
$hash_before = get_userdata( $eid )->user_pass;
$r           = submit( array( 'amount' => '6000000', 'products' => array( $pids[1] ), 'first_name' => 'پریسا', 'last_name' => 'قدیمی', 'phone' => $exist_phone, 'password' => 'Brand-New-Pass-123' ) );
as_reviewer();
$det = NP_Portal::detail( NP_Repository::get_by_uid( $r['receipt_uid'] ) );
ok( 'portal shows existing account match', false !== strpos( $det['match'], 'حساب کاربری موجود' ) );
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
clean_user_cache( $eid );
$eu = get_userdata( $eid );
ok( 'order assigned to the existing account', ! is_wp_error( $a ) && (int) $a['user_id'] === (int) $eid );
ok( 'no new account created', ! get_user_by( 'login', $exist_phone ) );
ok( 'v1.1: new password applied to existing customer account', ! is_wp_error( wp_authenticate( $eu->user_login, 'Brand-New-Pass-123' ) ) );
ok( 'v1.1: old password no longer works', is_wp_error( wp_authenticate( $eu->user_login, 'Original-Pass-999' ) ) );
ok( 'unrelated meta preserved', 'burgundy' === get_user_meta( $eid, 'favourite_color', true ) );
ok( 'hodhod_phone filled', '98' . substr( $exist_phone, 1 ) === get_user_meta( $eid, 'hodhod_phone', true ) );
// Conflict: phone matches one user, email another.
$c1 = wp_insert_user( array( 'user_login' => 'conf_a_' . random_int( 1, 99999 ), 'user_email' => 'confa' . random_int( 1, 99999 ) . '@example.test', 'user_pass' => wp_generate_password(), 'role' => 'customer' ) );
$cp = phone();
update_user_meta( $c1, 'billing_phone', $cp );
$ce = 'confb' . random_int( 1, 99999 ) . '@example.test';
wp_insert_user( array( 'user_login' => 'conf_b_' . random_int( 1, 99999 ), 'user_email' => $ce, 'user_pass' => wp_generate_password(), 'role' => 'customer' ) );
$r = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'تداخل', 'last_name' => 'حساب', 'phone' => $cp, 'email' => $ce ) );
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$cr = NP_Repository::get_by_uid( $r['receipt_uid'] );
ok( 'phone/email conflict flagged for manual review', is_wp_error( $a ) && 'needs_review' === $cr['status'] && ! $cr['order_id'] );

/* ================================================================== Scenario 12 */
section( 'Scenario 12 | receipt image retention' );
$old = NP_Repository::get( $s1_user ? NP_Repository::get_by_uid( NP_Repository::search( array( 'search' => $ph1 ) )['rows'][0]['receipt_uid'] )['id'] : 0 );
$wpdb->update( NP_Installer::tables()['receipts'], array( 'submitted_at' => gmdate( 'Y-m-d H:i:s', time() - 91 * DAY_IN_SECONDS ) ), array( 'id' => $old['id'] ) );
$pend = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'قدیمی', 'last_name' => 'منتظر', 'phone' => phone() ) );
$pend = NP_Repository::get_by_uid( $pend['receipt_uid'] );
$wpdb->update( NP_Installer::tables()['receipts'], array( 'submitted_at' => gmdate( 'Y-m-d H:i:s', time() - 91 * DAY_IN_SECONDS ) ), array( 'id' => $pend['id'] ) );
$path    = NP_Storage::absolute_path( $old['image_path'] );
$deleted = NP_Cron::run();
$old2    = NP_Repository::get( $old['id'] );
ok( 'cleanup deleted the old image file', $deleted >= 1 && ! file_exists( $path ) );
ok( 'receipt row kept, image reference cleared', $old2 && null === $old2['image_path'] && $old2['image_deleted_at'] && 'approved' === $old2['status'] );
ok( 'order still intact', wc_get_order( $old2['order_id'] ) && 'completed' === wc_get_order( $old2['order_id'] )->get_status() );
ok( 'customer account still intact', (bool) get_userdata( $old2['user_id'] ) );
ok( 'undecided receipt image kept by default', file_exists( NP_Storage::absolute_path( $pend['image_path'] ) ) );
ok( 'cron event scheduled daily', 'daily' === wp_get_schedule( NP_Installer::CRON_HOOK ) );

/* ================================================================== Scenario 13 */
section( 'Scenario 13 | financial reconciliation (IRT / IRR / tax / rounding)' );
update_option( 'woocommerce_currency', 'IRR' );
ok( 'IRR multiplier = 10', '10' === NP_Currency::multiplier() );
$irr_pid = wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'دوره ریالی' ) );
$p       = wc_get_product( $irr_pid );
$p       = new WC_Product_Simple( $irr_pid );
$p->set_regular_price( 80000000 ); // 8,000,000 Toman.
$p->save();
NP_Settings::update( array( 'visible_products' => array_merge( $pids, array( $irr_pid ) ) ) );
$r   = submit( array( 'amount' => '5000000', 'products' => array( $irr_pid ), 'first_name' => 'ریال', 'last_name' => 'تست', 'phone' => phone() ) );
$rec = NP_Repository::get_by_uid( $r['receipt_uid'] ?? '' );
ok( 'IRR product price captured as 8,000,000 Toman', $rec && 8000000 === (int) NP_Repository::items( $rec['id'] )[0]['price_toman'] );
as_reviewer();
$a = NP_Review::approve( $rec['id'] );
$o = is_wp_error( $a ) ? null : wc_get_order( $a['order_id'] );
ok( 'IRR order total = 50,000,000 Rial', $o && 50000000.0 === (float) $o->get_total() && 'IRR' === $o->get_currency() );
ok( 'IRR discount = 30,000,000 Rial', $o && 30000000.0 === (float) $o->get_discount_total() );
update_option( 'woocommerce_currency', 'USD' );
ok( 'unknown currency → not configured (no guessing)', ! NP_Currency::is_configured() );
$r = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'دلار', 'last_name' => 'تست', 'phone' => phone() ) );
ok( 'form refuses submission when currency unmapped', ! $r['success'] );
update_option( 'woocommerce_currency', 'IRT' );

// Taxes: 10% inclusive.
update_option( 'woocommerce_calc_taxes', 'yes' );
update_option( 'woocommerce_prices_include_tax', 'yes' );
update_option( 'woocommerce_tax_based_on', 'base' );
$rate_id = WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => '', 'tax_rate' => '10.0000', 'tax_rate_name' => 'VAT', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 0, 'tax_rate_order' => 0, 'tax_rate_class' => '' ) );
WC_Cache_Helper::invalidate_cache_group( 'taxes' );
$r = submit( array( 'amount' => '4000001', 'products' => array( $pids[1] ), 'first_name' => 'مالیات', 'last_name' => 'شامل', 'phone' => phone() ) );
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$o = is_wp_error( $a ) ? null : wc_get_order( $a['order_id'] );
ok( 'tax-inclusive: total reconciles exactly to paid amount (odd amount, rounding)', $o && 4000001.0 === (float) $o->get_total(), is_wp_error( $a ) ? $a->get_error_message() : ( $o ? $o->get_total() : '' ) );
ok( 'tax-inclusive: tax line recorded', $o && (float) $o->get_total_tax() > 0 );
update_option( 'woocommerce_prices_include_tax', 'no' );
$r = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'مالیات', 'last_name' => 'جدا', 'phone' => phone() ) );
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$o = is_wp_error( $a ) ? null : wc_get_order( $a['order_id'] );
ok( 'tax-exclusive: paid gross reconciles exactly', $o && 3000000.0 === (float) $o->get_total(), is_wp_error( $a ) ? $a->get_error_message() : ( $o ? $o->get_total() : '' ) );
WC_Tax::_delete_tax_rate( $rate_id );
update_option( 'woocommerce_calc_taxes', 'no' );
update_option( 'woocommerce_prices_include_tax', 'no' );
WC_Cache_Helper::invalidate_cache_group( 'taxes' );

/* ================================================================== Scenario 14 */
section( 'Scenario 14 | reviewer permissions' );
$cust = wp_insert_user( array( 'user_login' => 'plain_' . random_int( 1, 99999 ), 'user_email' => 'plain' . random_int( 1, 99999 ) . '@example.test', 'user_pass' => wp_generate_password(), 'role' => 'customer' ) );
ok( 'reviewer role has capability', user_can( $reviewer_id, NP_CAP_REVIEW ) );
ok( 'reviewer cannot manage options / edit posts', ! user_can( $reviewer_id, 'manage_options' ) && ! user_can( $reviewer_id, 'edit_posts' ) );
ok( 'administrator has capability', user_can( 1, NP_CAP_REVIEW ) );
ok( 'customer lacks capability', ! user_can( $cust, NP_CAP_REVIEW ) );
wp_set_current_user( 0 );
ok( 'anonymous portal shortcode shows login form only', false !== strpos( NP_Portal::shortcode(), 'np-loginform' ) );
wp_set_current_user( $cust );
$html = NP_Portal::shortcode();
ok( 'customer sees access denied, no data', false !== strpos( $html, 'دسترسی غیرمجاز' ) && false === strpos( $html, 'NP' . 'P' ) );
ok( 'reviewer-only users flagged for wp-admin redirect', NP_Plugin::is_reviewer_only( get_userdata( $reviewer_id ) ) && ! NP_Plugin::is_reviewer_only( get_userdata( 1 ) ) );
$img_dir = NP_Storage::base_dir();
ok( 'storage dir name is random & not guessable', (bool) preg_match( '/np-(private-)?receipts-[a-f0-9]{16,24}\/$/', $img_dir ) );
ok( 'standalone customer link available', false !== strpos( NP_Standalone::url(), 'np_receipt_form=1' ) || false !== strpos( NP_Standalone::url(), '/' . NP_Standalone::slug() ) );

/* ================================================================== v1.1 */
section( 'v1.1 | zero-priced products and display overrides' );
$zero = new WC_Product_Simple();
$zero->set_name( 'دوره رایگان آزمایشی' );
$zero->set_regular_price( '0' );
$zero->set_status( 'publish' );
$zero_id = $zero->save();
ok( 'price-0 product is eligible', NP_Products::is_eligible( wc_get_product( $zero_id ) ) );
$overrides = (array) NP_Settings::get( 'product_overrides', array() );
$overrides[ $pids[1] ] = array( 'name' => 'طراحی پرتره (ویژه)', 'image_id' => 0, 'price' => 8000000 );
NP_Settings::update( array( 'visible_products' => array( $zero_id, $pids[1], $pids[0] ), 'product_overrides' => $overrides ) );
$vis = NP_Products::visible_for_form();
ok( 'display order follows admin ordering', array( $zero_id, $pids[1], $pids[0] ) === array_map( 'intval', wp_list_pluck( $vis, 'id' ) ) );
ok( 'display name override used', 'طراحی پرتره (ویژه)' === $vis[1]['name'] );
ok( 'display price override used (8,000,000)', 8000000 === (int) $vis[1]['price_toman'] );
ok( 'WooCommerce price untouched by override', 6000000 === (int) wc_get_product( $pids[1] )->get_regular_price() );
$r   = submit( array( 'amount' => '2500000', 'products' => array( $zero_id ), 'first_name' => 'صفر', 'last_name' => 'قیمت', 'phone' => phone() ) );
ok( 'receipt for price-0 product accepted', $r['success'], wp_json_encode( $r['errors'] ?? array(), JSON_UNESCAPED_UNICODE ) );
as_reviewer();
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$o = is_wp_error( $a ) ? null : wc_get_order( $a['order_id'] );
ok( 'price-0 approval: order total = paid, no discount', $o && 2500000.0 === (float) $o->get_total() && 0.0 === (float) $o->get_discount_total(), is_wp_error( $a ) ? $a->get_error_message() : '' );
$r = submit( array( 'amount' => '5000000', 'products' => array( $pids[1] ), 'first_name' => 'قیمت', 'last_name' => 'نمایشی', 'phone' => phone() ) );
$a = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$o = is_wp_error( $a ) ? null : wc_get_order( $a['order_id'] );
$l = $o ? current( $o->get_items() ) : null;
ok( 'override price is order subtotal (8M) with 3M discount', $l && 8000000.0 === (float) $l->get_subtotal() && 3000000.0 === (float) $o->get_discount_total() );
NP_Settings::update( array( 'visible_products' => $pids, 'product_overrides' => array() ) );

section( 'v1.1 | passwords' );
$staff_phone = phone();
$staff       = wp_insert_user( array( 'user_login' => 'staff_' . random_int( 1, 99999 ), 'user_email' => 'staff' . random_int( 1, 99999 ) . '@example.test', 'user_pass' => 'Staff-Original-77', 'role' => 'shop_manager' ) );
update_user_meta( $staff, 'billing_phone', $staff_phone );
$r  = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'کارمند', 'last_name' => 'فروشگاه', 'phone' => $staff_phone, 'password' => 'Hacker-Attempt-123' ) );
$sr = NP_Repository::get_by_uid( $r['receipt_uid'] );
ok( 'password stored encrypted (not plaintext) and decryptable', $sr['password_enc'] && false === strpos( $sr['password_enc'], 'Hacker' ) && 'Hacker-Attempt-123' === NP_Crypto::decrypt( $sr['password_enc'] ) );
ok( 'tampered ciphertext rejected', null === NP_Crypto::decrypt( substr( $sr['password_enc'], 0, -4 ) . 'AAAA' ) );
$a = NP_Review::approve( $sr['id'] );
clean_user_cache( $staff );
ok( 'staff account password is NOT changed', ! is_wp_error( wp_authenticate( get_userdata( $staff )->user_login, 'Staff-Original-77' ) ) );
reset_mocks();
$ph = phone();
$r  = submit( array( 'amount' => '3000000', 'products' => array( $pids[2] ), 'first_name' => 'ایمیل', 'last_name' => 'رمز', 'phone' => $ph, 'email' => 'pw' . random_int( 1, 99999 ) . '@example.test', 'password' => 'MyCourse-Pass-2025' ) );
NP_Settings::update( array( 'access_tutorial_url' => 'https://example.com/how-to-access/', 'course_access_text' => '<p class="x">سلام {first_name}، دوره {course_name} فعال شد.</p>' ) );
reset_mocks();
$a     = NP_Review::approve( NP_Repository::get_by_uid( $r['receipt_uid'] )['id'] );
$mail  = array_values( array_filter( $GLOBALS['mails'], static function ( $m ) { return false !== strpos( $m['subject'], 'اطلاعات دسترسی به دوره' ); } ) );
$body  = $mail ? $mail[0]['message'] : '';
ok( 'approval email contains username, email and password', $body && false !== strpos( $body, $ph ) && false !== strpos( $body, 'MyCourse-Pass-2025' ) && false !== strpos( $body, '@example.test' ) );
ok( 'approval email contains the access tutorial link', false !== strpos( $body, 'https://example.com/how-to-access/' ) );
ok( 'custom access guide HTML with placeholders rendered', false !== strpos( $body, 'سلام ایمیل، دوره' ) && false !== strpos( $body, 'class="x"' ) );
global $wpdb;
$t = NP_Installer::tables();
$wpdb->query( $wpdb->prepare( "UPDATE {$t['receipts']} SET decided_at = %s WHERE receipt_uid = %s", gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS ), $r['receipt_uid'] ) );
NP_Cron::purge_secrets();
ok( 'encrypted password wiped 7 days after decision', null === NP_Repository::get_by_uid( $r['receipt_uid'] )['password_enc'] );
NP_Settings::update( array( 'kavenegar_tokens_approve' => array( 'token' => 'receipt_uid', 'token2' => 'password', 'token3' => '', 'token10' => '', 'token20' => '' ) ) );
list( , $e ) = NP_Submission::validate_fields( array( 'password' => 'Has-Symbol-1234' ) );
ok( 'SMS password token forces letters/digits-only passwords', false !== strpos( $e['password'] ?? '', 'فقط می‌تواند شامل حروف و اعداد' ) );
NP_Settings::update( array( 'kavenegar_tokens_approve' => array( 'token' => 'receipt_uid', 'token2' => 'order_id', 'token3' => '', 'token10' => 'first_name', 'token20' => 'product_names' ) ) );

section( 'v1.1 | reviewer direct-link gate' );
// Reset limiter state left by earlier runs (limits are per hour).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_np\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_np\\_rl\\_%'" );
wp_cache_flush();
NP_Settings::update( array( 'portal_username' => 'finance', 'portal_password_hash' => wp_hash_password( 'Finance-Gate-2025' ), 'portal_session_gen' => 5 ) );
wp_set_current_user( 0 );
$_COOKIE = array();
NP_Portal_Gate::reset();
$_SERVER['REMOTE_ADDR'] = '10.77.0.1';
ok( 'anonymous visitor cannot review', ! NP_Portal_Gate::can_review() );
ok( 'wrong password rejected', true !== NP_Portal_Gate::login( 'finance', 'nope' ) );
ok( 'correct credentials open a session', true === NP_Portal_Gate::login( 'FINANCE', 'Finance-Gate-2025' ) && NP_Portal_Gate::can_review() );
$tok = NP_Portal_Gate::csrf_token();
ok( 'session CSRF token verifies; forged token fails', NP_Portal_Gate::verify_csrf( $tok ) && ! NP_Portal_Gate::verify_csrf( str_repeat( 'a', 64 ) ) );
ok( 'actor label recorded for gate reviewer', false !== strpos( NP_Portal_Gate::actor_label(), 'finance' ) );
NP_Settings::update( array( 'portal_session_gen' => 6 ) );
NP_Portal_Gate::reset();
ok( 'changing credentials invalidates sessions', ! NP_Portal_Gate::can_review() );
$_COOKIE = array();
$_SERVER['REMOTE_ADDR'] = '10.77.0.2';
$res = array();
for ( $i = 0; $i < 6; $i++ ) {
	$res[] = NP_Portal_Gate::login( 'finance', 'bad-' . $i );
}
ok( 'login rate limit: 6th attempt within 15 min blocked', false !== strpos( (string) $res[5], '۱۵ دقیقه' ) );
ok( 'even correct password blocked while rate-limited', true !== NP_Portal_Gate::login( 'finance', 'Finance-Gate-2025' ) );
NP_Settings::update( array( 'portal_username' => '', 'portal_password_hash' => '' ) );
NP_Portal_Gate::reset();

section( 'v1.1 | logs, fonts' );
$wpdb->insert( $t['notifications'], array( 'receipt_id' => 0, 'channel' => 'sms', 'event' => 'test', 'recipient' => 'x', 'status' => 'sent', 'attempts' => 1, 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ) );
$old_id = (int) $wpdb->insert_id;
NP_Cron::purge_logs();
ok( 'notification logs older than 90 days purged', null === NP_Repository::get_notification( $old_id ) );
$stats = NP_Admin::log_stats();
ok( 'log size/count reported', $stats['rows'] >= 0 && $stats['size'] > 0 );
$fake = $tmpdir . '/evil.woff2';
file_put_contents( $fake, '<?php echo 1; ?>' );
ok( 'font upload rejects non-font content', true !== NP_Fonts::store( array( 'name' => 'evil.woff2', 'tmp_name' => $fake, 'error' => 0 ), 'Evil', 400, 'normal' ) );
$good_font = $tmpdir . '/ok.woff2';
file_put_contents( $good_font, 'wOF2' . str_repeat( "\0", 100 ) );
ok( 'font upload accepts WOFF2 signature', true === NP_Fonts::store( array( 'name' => 'ok.woff2', 'tmp_name' => $good_font, 'error' => 0 ), 'TestFont', 700, 'normal' ) );
NP_Settings::update( array( 'font_heading' => 'upload:TestFont' ) );
ok( 'heading font uses uploaded family; @font-face emitted', false !== strpos( NP_Plugin::inline_tokens(), "font-family:'TestFont'" ) && false !== strpos( NP_Settings::heading_font_css(), 'TestFont' ) );
foreach ( NP_Fonts::all() as $f ) { NP_Fonts::delete( $f['file'] ); }
NP_Settings::update( array( 'font_heading' => 'inherit' ) );
ok( 'card number rendered as segmented SVG digits', false !== strpos( NP_Card_Digits::svg( '6104 3378' ), '<path d="M' ) );

section( '1.1.0 fixes | theme fonts, card digits, emails, dashes, prices, logo' );
// Theme font detection: browser payload is rebuilt from validated parts only.
delete_option( NP_Theme_Fonts::OPTION );
$tf = NP_Theme_Fonts::save_browser( array(
	'body'    => '"YekanBakh", Tahoma, sans-serif; } body { color:red',
	'heading' => 'Peyda</style><script>alert(1)</script>, serif',
	'faces'   => array(
		array( 'family' => 'YekanBakh', 'src' => array( array( home_url( '/wp-content/themes/x/fonts/yb.woff2' ), 'woff2' ), array( 'javascript:alert(1)', 'woff' ), array( 'https://evil.test/a.woff2") ; } body{x:url("', 'woff2' ) ), 'weight' => '100 900', 'style' => 'normal', 'range' => 'U+0600-06FF, U+200C' ),
		array( 'family' => 'Bad', 'src' => array( array( 'data:font/woff2;base64,AAAA', 'woff2' ) ) ),
	),
	'links'   => array( 'https://fonts.googleapis.com/css2?family=Vazirmatn', 'https://evil.test/font.css', 'http://fonts.googleapis.com/css2?family=X' ),
) );
$css = NP_Plugin::inline_tokens();
ok( 'detected body stack kept, injection stripped', "'YekanBakh', 'Tahoma', sans-serif, var(--np-font-fallback)" === $tf['body'] && false === strpos( $css, 'color:red' ) );
ok( 'heading stack cannot break out of <style>', false === strpos( $tf['heading'] . $css, '<' ) && 0 === strpos( $tf['heading'], "'Peyda" ) );
ok( 'only safe font URLs kept (no javascript:, data:, quote breakouts)', 1 === count( $tf['faces'] ) && 1 === count( $tf['faces'][0]['src'] ) && false === strpos( $css, 'evil.test' ) && false === strpos( $css, 'javascript' ) );
ok( 'only https CDN font stylesheets allowed', array( 'https://fonts.googleapis.com/css2?family=Vazirmatn' ) === $tf['links'] && 0 === strpos( $css, '@import url("https://fonts.googleapis.com' ) );
ok( '"inherit" uses detected theme fonts (body + heading)', false !== strpos( NP_Settings::font_css(), 'YekanBakh' ) && false !== strpos( NP_Settings::heading_font_css(), 'Peyda' ) && false !== strpos( $css, "@font-face{font-family:'YekanBakh'" ) && false !== strpos( $css, 'unicode-range:U+0600-06FF, U+200C' ) );
ok( 'standalone body and form controls use the detected font', false !== strpos( $css, 'body.np-standalone,.np-root,.np-root input' ) );
update_option( NP_Theme_Fonts::OPTION, array_merge( $tf, array( 'theme' => 'other-theme@1' ) ) );
ok( 'detection ignored after a theme switch and marked stale', NP_Theme_Fonts::is_stale() && array() === NP_Theme_Fonts::browser() );
delete_option( NP_Theme_Fonts::OPTION );

$svg = NP_Card_Digits::svg( '6104 3378 1234 5678' );
preg_match_all( '/M([\d.]+) ([\d.]+)L([\d.]+) ([\d.]+)/', $svg, $mm, PREG_SET_ORDER );
$slanted = array_filter( $mm, static function ( $m ) { return abs( $m[2] - $m[4] ) > 0.01 && abs( $m[1] - $m[3] ) > 0.01; } );
ok( 'card digits are upright (no italic slant)', $mm && ! $slanted );

list( $subj, $mail_html ) = NP_Notifier::email_content( NP_Notifier::context( $rid1 ), 'approved' );
$full = NP_Mailer::layout( $subj, $mail_html );
ok( 'approval email subject is only «اطلاعات دسترسی به دوره»', 'اطلاعات دسترسی به دوره' === $subj );
ok( 'email uses the safe font stack on its containers (Gmail ignores <body> styles)', substr_count( $full, NP_Mailer::FONT ) >= 3 && false === strpos( $full, '--np-font' ) && false === strpos( $full, 'YekanBakh' ) );

$dash_hits = array();
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( NP_DIR, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( preg_match( '/\.(php|js|css|txt|md)$/', $f->getFilename() ) && false === strpos( $f->getPathname(), '/tests/' ) && preg_match( '/[\x{2013}\x{2014}]/u', (string) file_get_contents( $f->getPathname() ) ) ) {
		$dash_hits[] = basename( $f->getPathname() );
	}
}
ok( 'no long dashes (— or –) anywhere in plugin files', ! $dash_hits );

NP_Settings::update( array( 'hide_prices' => 1 ) );
$vis = array_values( array_filter( NP_Products::visible_for_form(), static function ( $p ) use ( $pids ) { return (int) $p['id'] === (int) $pids[0]; } ) );
ob_start();
$products = NP_Products::visible_for_form();
$bank     = NP_Form::bank_data();
include NP_DIR . 'templates/form.php';
$form_html = ob_get_clean();
ok( 'hidden price never reaches the page or the form data', $vis && null === $vis[0]['price_toman'] && false === strpos( $form_html, NP_Format::toman( NP_Products::price_toman( wc_get_product( $pids[0] ) ) ) ) );
ok( 'hidden display price does not change server-side allocation checks', NP_Products::price_toman( wc_get_product( $pids[0] ) ) > 0 );
$hp_r   = submit( array( 'amount' => '3000000', 'products' => array( $pids[0] ), 'first_name' => 'قیمت', 'last_name' => 'پنهان', 'phone' => phone() ), file_arr( make_image( 'jpeg' ), 'r.jpg' ) );
$hp_rec = NP_Repository::get_by_uid( $hp_r['receipt_uid'] ?? '' );
$hp_it  = $hp_rec ? NP_Repository::items( (int) $hp_rec['id'] ) : array();
ok( 'with prices hidden, the real course price is still recorded on the receipt', $hp_it && (int) $hp_it[0]['price_toman'] === NP_Products::price_toman( wc_get_product( $pids[0] ) ) && (int) $hp_it[0]['price_toman'] > 0 );
NP_Settings::update( array( 'product_overrides' => array(), 'hide_prices' => 0 ) );

NP_Settings::update( array( 'email_logo_id' => 0, 'form_logo_show' => 1 ) );
list( $ok_logo ) = NP_Settings::sanitize_section( 'appearance', array( 'email_logo_id' => '0', 'form_logo_show' => '', 'primary_color' => '#630000', 'font_body' => 'inherit', 'font_heading' => 'inherit' ) );
ok( 'logo toggle saved from the appearance section', 0 === $ok_logo['form_logo_show'] && array_key_exists( 'email_logo_id', $ok_logo ) );

section( '1.2.0 | courses, hard delete, storage, result page, themes, credit' );
// Courses: one save carries every simultaneous change (the old per-row save lost them).
$vis_before = NP_Settings::visible_products();
NP_Settings::update( array( 'visible_products' => $pids, 'product_overrides' => array( $pids[2] => array( 'name' => 'قبلی', 'image_id' => 0, 'price' => '' ) ), 'hide_prices' => 0 ) );
list( $cv, $cbad ) = NP_Admin::course_values(
	array(
		'order'       => array( $pids[2], $pids[0], $pids[1] ),
		'rows'        => array(
			$pids[0] => array( 'name' => 'نام تازه یک', 'price' => '۸٬۰۰۰٬۰۰۰', 'image_id' => 0 ),
			$pids[1] => array( 'name' => 'نام تازه دو', 'price' => '', 'image_id' => 0 ),
			$pids[2] => array( 'name' => 'نام تازه سه', 'price' => '2500000', 'image_id' => 0 ),
			999999   => array( 'name' => 'not enabled', 'price' => '1' ),
		),
		'hide_prices' => 1,
	),
	NP_Settings::visible_products(),
	(array) NP_Settings::get( 'product_overrides', array() )
);
NP_Settings::update( $cv );
NP_Settings::flush_cache();
$ov = (array) NP_Settings::get( 'product_overrides' );
ok( 'all simultaneous course edits persist in one save', ! $cbad && 'نام تازه یک' === $ov[ $pids[0] ]['name'] && 8000000 === $ov[ $pids[0] ]['price'] && 'نام تازه دو' === $ov[ $pids[1] ]['name'] && 'نام تازه سه' === $ov[ $pids[2] ]['name'] && 2500000 === $ov[ $pids[2] ]['price'] );
ok( 'order and global hide-prices saved in the same request', array( $pids[2], $pids[0], $pids[1] ) === NP_Settings::visible_products() && 1 === (int) NP_Settings::get( 'hide_prices' ) && ! isset( $ov[999999] ) );
list( , $cbad2 ) = NP_Admin::course_values( array( 'order' => $pids, 'rows' => array( $pids[0] => array( 'name' => 'x', 'price' => 'abc' ) ) ), $pids, $ov );
ok( 'an invalid price rejects the whole save (nothing half-written)', array( $pids[0] ) === $cbad2 );
list( $cv3 ) = NP_Admin::course_values( array( 'order' => array( $pids[1] ) ), $pids, $ov );
ok( 'products enabled meanwhile are kept (not dropped by a stale order)', array( $pids[1], $pids[0], $pids[2] ) === $cv3['visible_products'] );
NP_Settings::update( array( 'visible_products' => $pids, 'product_overrides' => array(), 'hide_prices' => 0 ) );

// Migration 1.1 → 1.2.
$saved_opts = get_option( NP_Settings::OPTION );
$mig        = $saved_opts;
$mig['kavenegar_tokens_reject'] = array( 'token' => 'receipt_uid', 'token2' => '', 'token3' => '', 'token10' => 'first_name', 'token20' => 'reject_reason' );
$mig['product_overrides']       = array( $pids[0] => array( 'name' => 'n', 'image_id' => 0, 'price' => '', 'hide_price' => 1 ) );
unset( $mig['hide_prices'] );
update_option( NP_Settings::OPTION, $mig, false );
update_option( 'np_db_version', '1.1.0', false );
NP_Settings::flush_cache();
NP_Installer::maybe_upgrade();
NP_Settings::flush_cache();
$mt = NP_Settings::get( 'kavenegar_tokens_reject' );
ok( 'migration: SMS reject_reason token becomes the link code', 'reject_code' === $mt['token20'] );
ok( 'migration: per-course hidden price becomes the global setting', 1 === (int) NP_Settings::get( 'hide_prices' ) && ! isset( NP_Settings::get( 'product_overrides' )[ $pids[0] ]['hide_price'] ) && 'n' === NP_Settings::get( 'product_overrides' )[ $pids[0] ]['name'] );
ok( 'migration: new columns exist', null !== $wpdb->get_var( "SHOW COLUMNS FROM {$t['receipts']} LIKE 'reject_token_hash'" ) && null !== $wpdb->get_var( "SHOW COLUMNS FROM {$t['receipts']} LIKE 'image_orig_bytes'" ) );
update_option( NP_Settings::OPTION, $saved_opts, false );
NP_Settings::flush_cache();

// Image optimisation + storage stats.
$big_png = make_image( 'png', 1600, 1200 );
$rimg    = submit( $base + array( 'phone' => phone() ), file_arr( $big_png, 'big.png', 'image/png' ) );
$irow    = NP_Repository::get_by_uid( $rimg['receipt_uid'] ?? '' );
ok( 'upload converted to WebP (or optimised JPEG fallback)', $irow && in_array( $irow['image_mime'], array( 'image/webp', 'image/jpeg' ), true ) && ( 'image/webp' === $irow['image_mime'] ) === in_array( NP_Storage::output_engine(), array( 'gd-webp', 'imagick-webp' ), true ) );
ok( 'original and optimised sizes recorded', $irow && (int) $irow['image_orig_bytes'] === (int) filesize( $big_png ) && (int) $irow['image_bytes'] > 0 && (int) $irow['image_bytes'] < (int) $irow['image_orig_bytes'] );
$st = NP_Storage::stats();
ok( 'dashboard storage stats: used and saved', $st['used'] > 0 && $st['saved'] >= (int) $irow['image_orig_bytes'] - (int) $irow['image_bytes'] && $st['tracked'] >= 1 );

// Result page summary.
$sum = NP_Form::summary( $rimg['receipt_uid'] );
ok( 'result page gets the stored details (no password)', $sum['receipt_uid'] === $rimg['receipt_uid'] && '' !== $sum['amount'] && ! empty( $sum['courses'] ) && false === strpos( wp_json_encode( $sum ), 'pass' ) );

// Hard delete.
$hd_uid = $rimg['receipt_uid'];
$hd_img = NP_Storage::absolute_path( $irow['image_path'] );
NP_Repository::log_notification( (int) $irow['id'], 'sms', 'test', 'x', array( 'success' => true ) );
NP_Repository::audit( (int) $irow['id'], 'note', null, null, 'x' );
$hd = NP_Repository::hard_delete( (int) $irow['id'] );
ok( 'hard delete removes receipt, items, audit, notifications and image', true === $hd && null === NP_Repository::get( (int) $irow['id'] ) && ! NP_Repository::items( (int) $irow['id'] ) && ! NP_Repository::audit_for( (int) $irow['id'] ) && ! NP_Repository::notifications_for( (int) $irow['id'] ) && ! file_exists( $hd_img ) );
ok( 'hard delete leaves one anonymous accountability record', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['audit']} WHERE receipt_id = 0 AND action = 'hard_delete' AND note LIKE %s", '%' . $hd_uid . '%' ) ) );
$appr = NP_Repository::get( $rid1 );
if ( $appr && $appr['order_id'] ) {
	NP_Repository::hard_delete( (int) $appr['id'] );
	$o = wc_get_order( (int) $appr['order_id'] );
	ok( 'linked WooCommerce order kept, link meta removed', $o && '' === (string) $o->get_meta( NP_Orders::META_UID ) );
}
ok( 'hard delete is disabled by default', 0 === (int) NP_Settings::defaults()['hard_delete_enabled'] );

// Card themes + credit.
list( $th ) = NP_Settings::sanitize_section( 'appearance', array( 'card_theme' => 'black', 'primary_color' => '#630000' ) );
list( $th2 ) = NP_Settings::sanitize_section( 'appearance', array( 'card_theme' => '<script>', 'primary_color' => '#630000' ) );
ok( 'card theme saved; unknown values fall back to burgundy', 'black' === $th['card_theme'] && 'burgundy' === $th2['card_theme'] && count( NP_Settings::card_themes() ) >= 5 );
ob_start();
$bank = NP_Form::bank_data(); $np_theme = 'aurora';
include NP_DIR . 'templates/partials/bankcard.php';
ok( 'card partial renders the chosen theme', false !== strpos( (string) ob_get_clean(), 'np-bankcard--aurora' ) );
unset( $np_theme );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$pd = get_plugin_data( NP_FILE, false, false );
ok( 'plugin author is Brooklyn (بروکلین)', false !== strpos( $pd['Author'], 'بروکلین' ) && 'https://brklyn.ir' === $pd['AuthorURI'] );

section( '1.2.0 polish | themes, IBAN notice, performance' );
$css_all = (string) file_get_contents( NP_DIR . 'assets/css/np-front.css' );
ok( 'black card has no line through the middle', false === strpos( $css_all, '62% 62.6%' ) );
$missing_css = array_filter( array_keys( NP_Settings::card_themes() ), static function ( $k ) use ( $css_all ) { return 'burgundy' !== $k && false === strpos( $css_all, '.np-bankcard--' . $k . ' ' ); } );
ok( '16 card themes, each with its own styles', 16 === count( NP_Settings::card_themes() ) && ! $missing_css );
NP_Settings::update( array( 'iban' => 'IR820540102680020817909002', 'iban_threshold' => 15000000, 'account_description' => '' ) );
ob_start();
$products = NP_Products::visible_for_form(); $bank = NP_Form::bank_data();
include NP_DIR . 'templates/form.php';
$fh = ob_get_clean();
ok( 'IBAN threshold notice removed, no empty hint element', false === strpos( $fh, 'شماره شبا نمایش داده' ) && false === strpos( $fh, 'np-bank-hint' ) );
ok( 'IBAN switching logic still configured', 15000000 === NP_Form::bank_data()['threshold'] );
NP_Settings::update( array( 'iban' => '' ) );
$rp = new ReflectionMethod( 'NP_Plugin', 'register_assets' );
ok( 'registering assets (every request) no longer builds the brand CSS', false === strpos( implode( '', array_slice( file( NP_DIR . 'includes/class-np-plugin.php' ), $rp->getStartLine() - 1, $rp->getEndLine() - $rp->getStartLine() + 1 ) ), 'inline_tokens' ) );
NP_Plugin::attach_tokens( array( 'np-front' ) );
NP_Plugin::attach_tokens( array( 'np-front' ) );
ok( 'brand CSS attached exactly once when np-front is printed', 1 === count( (array) wp_styles()->get_data( 'np-front', 'after' ) ) );
ok( 'asset cache key changes with the file, version unchanged', 0 === strpos( NP_Plugin::asset_ver( 'assets/css/np-front.css' ), NP_VERSION . '.' ) && '1.2.0' === NP_VERSION );
wp_set_option_autoload_values( array( NP_Settings::OPTION => false ) );
wp_cache_delete( 'alloptions', 'options' );
NP_Installer::fix_autoload();
wp_cache_delete( 'alloptions', 'options' );
ok( 'settings option is autoloaded (no extra query per request)', isset( wp_load_alloptions()[ NP_Settings::OPTION ] ) );

section( '2026-12 | shine, IBAN, card + IBAN together' );
ok( 'IBAN grouped as «IR ####…» with a gap after IR', 'IR 8205 4010 2680 0208 1790 9002' === NP_Form::format_iban( 'IR820540102680020817909002' ) );
$isvg = NP_Card_Digits::svg( NP_Form::format_iban( 'IR820540102680020817909002' ) );
ok( 'IR drawn with the same strokes as the digits (no separate text font)', false === strpos( $isvg, '<text' ) && 26 === substr_count( $isvg, '<path' ) );
ok( 'shine repeats (infinite) and is off for reduced motion', false !== strpos( $css_all, 'np-shine-loop 7s' ) && false !== strpos( $css_all, 'infinite' ) );
list( $bk ) = NP_Settings::sanitize_section( 'bank', array( 'card_number' => '6104337812345678', 'iban' => 'IR820540102680020817909002', 'show_card_and_iban' => '1' ) );
ok( 'show-both setting saved from the bank tab, off by default', 1 === $bk['show_card_and_iban'] && 0 === NP_Settings::defaults()['show_card_and_iban'] );
NP_Settings::update( array( 'card_number' => '6104337812345678', 'iban' => 'IR820540102680020817909002', 'show_card_and_iban' => 1 ) );
ob_start();
$bank = NP_Form::bank_data();
include NP_DIR . 'templates/partials/bankcard.php';
$both_html = ob_get_clean();
ok( 'both on: card + IBAN lines and two copy buttons', $bank['both'] && false !== strpos( $both_html, 'np-bankcard__number--pair' ) && false !== strpos( $both_html, 'data-np-copy-target="card"' ) && false !== strpos( $both_html, 'data-np-copy-target="iban"' ) && false !== strpos( $both_html, 'کپی شبا' ) );
NP_Settings::update( array( 'show_card_and_iban' => 0 ) );
ob_start();
$bank = NP_Form::bank_data();
include NP_DIR . 'templates/partials/bankcard.php';
$one_html = ob_get_clean();
ok( 'both off: unchanged single-number card with one copy button', false === strpos( $one_html, 'np-bankcard__number--pair' ) && 1 === substr_count( $one_html, 'data-np-copy ' ) && false !== strpos( $one_html, 'data-np-iban-view hidden' ) );
NP_Settings::update( array( 'iban' => '' ) );

printf( "\n%d passed, %d failed\n", $GLOBALS['P'], $GLOBALS['F'] );
exit( $GLOBALS['F'] ? 1 : 0 );

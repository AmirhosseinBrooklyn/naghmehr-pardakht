<?php
/**
 * Dependency-free unit tests for pure helpers.
 * Run: php tests/unit/run-unit.php
 *
 * @package NaghmehPardakht
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../../includes/class-np-validator.php';
require __DIR__ . '/../../includes/class-np-allocation.php';
require __DIR__ . '/../../includes/class-np-format.php';
require __DIR__ . '/../../includes/class-np-settings.php';
require __DIR__ . '/../../includes/integrations/class-np-kavenegar.php';

$GLOBALS['np_pass'] = 0;
$GLOBALS['np_fail'] = 0;
function t( $name, $cond ) {
	if ( $cond ) {
		$GLOBALS['np_pass']++;
		echo "  ✓ $name\n";
	} else {
		$GLOBALS['np_fail']++;
		echo "  ✗ FAIL: $name\n";
	}
}

echo "Validator\n";
t( 'Persian digits normalised', '09123456789' === NP_Validator::normalize_digits( '۰۹۱۲۳۴۵۶۷۸۹' ) );
t( 'Arabic digits normalised', '0912' === NP_Validator::normalize_digits( '٠٩١٢' ) );
t( 'valid mobile', NP_Validator::is_valid_mobile( '09123456789' ) );
t( '10-digit mobile rejected', ! NP_Validator::is_valid_mobile( '0912345678' ) );
t( '12-digit mobile rejected', ! NP_Validator::is_valid_mobile( '091234567890' ) );
t( 'non-09 rejected', ! NP_Validator::is_valid_mobile( '08123456789' ) );
t( '+98 normalised', '09123456789' === NP_Validator::normalize_phone( '+98 912 345 6789' ) );
t( 'hodhod format', '989123456789' === NP_Validator::to_hodhod_format( '09123456789' ) );
t( 'hodhod empty for invalid', '' === NP_Validator::to_hodhod_format( '' ) );
t( 'Persian name ok', NP_Validator::is_valid_persian_name( 'محمدرضا' ) );
t( 'Persian name with ZWNJ ok', NP_Validator::is_valid_persian_name( NP_Validator::normalize_name( "علی\u{200C}اکبر" ) ) );
t( 'Persian name with space ok', NP_Validator::is_valid_persian_name( 'سید علی' ) );
t( 'Arabic ي/ك normalised then ok', NP_Validator::is_valid_persian_name( NP_Validator::normalize_name( 'علي كريمي' ) ) );
t( 'Latin name rejected', ! NP_Validator::is_valid_persian_name( 'Ali' ) );
t( 'mixed name rejected', ! NP_Validator::is_valid_persian_name( 'علیAli' ) );
t( 'name with digits rejected', ! NP_Validator::is_valid_persian_name( 'علی۲' ) );
t( 'password short', '' !== NP_Validator::password_error( 'abc123' ) );
t( 'password no digit', '' !== NP_Validator::password_error( 'abcdefghijklmn' ) );
t( 'password no letter', '' !== NP_Validator::password_error( '123456789012' ) );
t( 'password ok', '' === NP_Validator::password_error( 'receiptpass2024' ) );
t( 'amount with separators', 12500000 === NP_Validator::parse_amount( '۱۲٬۵۰۰٬۰۰۰' ) );
t( 'amount with commas', 5000000 === NP_Validator::parse_amount( '5,000,000' ) );
t( 'amount letters rejected', null === NP_Validator::parse_amount( '5e6' ) );
t( 'amount negative rejected', null === NP_Validator::parse_amount( '-500' ) );
t( 'IBAN valid checksum', NP_Validator::is_valid_iban( 'IR820540102680020817909002' ) );
t( 'IBAN bad checksum', ! NP_Validator::is_valid_iban( 'IR820540102680020817909003' ) );

echo "Allocation\n";
t( 'equal split 2', array( 5000000, 5000000 ) === NP_Allocation::equal_split( 10000000, 2 ) );
t( 'split 3 remainder last', array( 3333333, 3333333, 3333334 ) === NP_Allocation::equal_split( 10000000, 3 ) );
t( 'split sum preserved', 7777777 === array_sum( NP_Allocation::equal_split( 7777777, 7 ) ) );
$items = array(
	array( 'product_name' => 'A', 'price_toman' => 10000000, 'allocated_toman' => 5000000 ),
	array( 'product_name' => 'B', 'price_toman' => 3000000, 'allocated_toman' => 5000000 ),
);
t( 'over-price allocation flagged', 1 === count( NP_Allocation::problems( 10000000, $items ) ) );
t( 'sum mismatch flagged', count( NP_Allocation::problems( 9000000, array( $items[0] ) ) ) === 1 );

echo "Jalali\n";
t( '2024-03-20 = 1403/01/01', array( 1403, 1, 1 ) === NP_Format::gregorian_to_jalali( 2024, 3, 20 ) );
t( '2026-12-05 = 1405/09/14', array( 1405, 9, 14 ) === NP_Format::gregorian_to_jalali( 2026, 12, 5 ) );
t( 'round trip', array( 2026, 12, 5 ) === NP_Format::jalali_to_gregorian( 1405, 9, 14 ) );

echo "Kavenegar token sanitiser\n";
t( 'token strips spaces', 'علیرضایی' === NP_Kavenegar::sanitize_token( 'token', 'علی رضایی' ) );
t( 'token10 keeps <=5 spaces', 5 === substr_count( NP_Kavenegar::sanitize_token( 'token10', 'a b c d e f g h' ), ' ' ) );
t( 'token20 keeps <=8 spaces', 8 === substr_count( NP_Kavenegar::sanitize_token( 'token20', 'a b c d e f g h i j k l' ), ' ' ) );
t( 'token max 100 chars', 100 === mb_strlen( NP_Kavenegar::sanitize_token( 'token', str_repeat( 'ab', 80 ) ) ) );
t( 'token removes punctuation', 'NP12AB' === NP_Kavenegar::sanitize_token( 'token', 'NP-12_AB!' ) );
t( 'token digits normalised', '123' === NP_Kavenegar::sanitize_token( 'token', '۱۲۳' ) );

printf( "\n%d passed, %d failed\n", $GLOBALS['np_pass'], $GLOBALS['np_fail'] );
exit( $GLOBALS['np_fail'] ? 1 : 0 );

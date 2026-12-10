<?php
/**
 * Public receipt submission page: [naghmeh_pardakht_form].
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Form {

	public static function shortcode() {
		wp_enqueue_style( 'np-front' );
		if ( ! function_exists( 'WC' ) ) {
			return '<div class="np-root"><div class="np-alert np-alert--error">فرم ثبت رسید موقتاً در دسترس نیست.</div></div>';
		}
		$products = NP_Products::visible_for_form();
		$bank     = self::bank_data();

		wp_enqueue_script( 'np-form' );
		wp_localize_script(
			'np-form',
			'NPForm',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'maxBytes'     => (int) NP_Settings::get( 'max_upload_mb', 10 ) * 1024 * 1024,
				'maxMb'        => (int) NP_Settings::get( 'max_upload_mb', 10 ),
				'minAmount'    => (int) NP_Settings::get( 'min_amount', 10000 ),
				'maxAmount'    => (int) NP_Settings::get( 'max_amount', 5000000000 ),
				'threshold'    => (int) $bank['threshold'],
				'showBoth'     => (bool) $bank['both'],
				'hasIban'      => '' !== $bank['iban'],
				'hasCard'      => '' !== $bank['card'],
				'products'     => $products,
				'pwAlnum'      => NP_Settings::sms_sends_password(),
			)
		);

		ob_start();
		include NP_DIR . 'templates/form.php';
		return ob_get_clean();
	}

	public static function bank_data() {
		$logo_id = (int) NP_Settings::get( 'bank_logo_id', 0 );
		return array(
			'name'        => (string) NP_Settings::get( 'bank_name', '' ),
			'card'        => (string) NP_Settings::get( 'card_number', '' ),
			'iban'        => (string) NP_Settings::get( 'iban', '' ),
			'holder'      => (string) NP_Settings::get( 'account_holder', '' ),
			'description' => (string) NP_Settings::get( 'account_description', '' ),
			'logo'        => $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '',
			'threshold'   => (int) NP_Settings::get( 'iban_threshold', 15000000 ),
			// Both lines only make sense when both numbers exist.
			'both'        => NP_Settings::get( 'show_card_and_iban', 0 ) && '' !== (string) NP_Settings::get( 'card_number', '' ) && '' !== (string) NP_Settings::get( 'iban', '' ),
		);
	}

	public static function format_card( $card ) {
		return trim( chunk_split( $card, 4, ' ' ) );
	}

	/** «IR 8205 4010 2680 0208 1790 9002»: country code apart, then the 24 digits in groups of four. */
	public static function format_iban( $iban ) {
		$iban = strtoupper( preg_replace( '/\s+/', '', (string) $iban ) );
		if ( 0 === strpos( $iban, 'IR' ) ) {
			return 'IR ' . trim( chunk_split( substr( $iban, 2 ), 4, ' ' ) );
		}
		return trim( chunk_split( $iban, 4, ' ' ) );
	}

	/** Fresh nonce + form timestamp, fetched by JS so cached pages still work. */
	public static function ajax_form_nonce() {
		nocache_headers();
		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( NP_Submission::NONCE_ACTION ),
				'ts'    => NP_Submission::form_token(),
			)
		);
	}

	/**
	 * What the customer just submitted, read back from the saved record so the result page
	 * shows exactly what was stored. Never includes the password.
	 */
	public static function summary( $uid ) {
		$r = NP_Repository::get_by_uid( $uid );
		if ( ! $r ) {
			return array( 'receipt_uid' => $uid );
		}
		$courses = array();
		foreach ( NP_Repository::items( (int) $r['id'] ) as $it ) {
			$courses[] = array(
				'name'   => (string) $it['product_name'],
				'amount' => NP_Format::toman( $it['allocated_toman'] ),
			);
		}
		return array(
			'receipt_uid' => $r['receipt_uid'],
			'name'        => trim( $r['first_name'] . ' ' . $r['last_name'] ),
			'phone'       => $r['is_overseas'] ? '' : NP_Validator::to_persian_digits( (string) $r['phone'] ),
			'email'       => NP_Accounts::is_fallback_email( (string) $r['email'] ) ? '' : (string) $r['email'],
			'amount'      => NP_Format::toman( $r['amount_toman'] ),
			'date'        => NP_Format::jdate( $r['submitted_at'] ),
			'courses'     => $courses,
			'overseas'    => (bool) $r['is_overseas'],
		);
	}

	public static function ajax_submit_receipt() {
		nocache_headers();
		$post   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified in NP_Submission::handle().
		$file   = isset( $_FILES['receipt'] ) ? $_FILES['receipt'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$result = NP_Submission::handle( is_array( $post ) ? $post : array(), $file );
		if ( $result['success'] ) {
			wp_send_json_success( self::summary( (string) $result['receipt_uid'] ) );
		}
		wp_send_json_error( array( 'errors' => $result['errors'] ), 422 );
	}
}

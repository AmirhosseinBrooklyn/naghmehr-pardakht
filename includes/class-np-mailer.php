<?php
/**
 * Persian RTL HTML emails sent through wp_mail() (compatible with SMTP plugins).
 * Layout uses table markup + inline styles for email clients; admins can add CSS.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Mailer {

	/**
	 * Email font: a standard stack that renders Persian well in Gmail, Outlook and Apple Mail.
	 * Theme fonts are never used in emails. Set inline on every container because Gmail
	 * ignores styles on <body> and most <head> CSS.
	 */
	const FONT = "Tahoma, 'Segoe UI', Calibri, Arial, sans-serif";

	/** @return array{success:bool,code?:string,message?:string} */
	public static function send( $to, $subject, $inner_html ) {
		$html    = self::layout( $subject, $inner_html );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$error   = null;
		$catch   = static function ( $wp_error ) use ( &$error ) {
			$error = $wp_error;
		};
		add_action( 'wp_mail_failed', $catch );
		$ok = wp_mail( $to, $subject, $html, $headers );
		remove_action( 'wp_mail_failed', $catch );
		if ( ! $ok ) {
			return array(
				'success' => false,
				'code'    => 'wp_mail',
				'message' => 'ارسال ایمیل ناموفق بود' . ( $error instanceof WP_Error ? ': ' . $error->get_error_message() : '.' ),
			);
		}
		return array( 'success' => true );
	}

	public static function color() {
		return sanitize_hex_color( NP_Settings::get( 'primary_color', '#630000' ) ) ?: '#630000';
	}

	/** Logo for the email header: plugin setting, else the theme's custom logo. */
	public static function logo_url() {
		$id = (int) NP_Settings::get( 'email_logo_id', 0 );
		if ( ! $id ) {
			$id = (int) get_theme_mod( 'custom_logo' );
		}
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	public static function layout( $title, $inner_html ) {
		$color      = self::color();
		$logo       = self::logo_url();
		$custom_css = (string) NP_Settings::get( 'email_custom_css', '' );
		ob_start();
		include NP_DIR . 'templates/emails/layout.php';
		return ob_get_clean();
	}

	/** Two-column details table. */
	public static function rows( array $rows ) {
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="np-m-rows" style="border-collapse:collapse;margin:4px 0;font-family:' . self::FONT . ';">';
		foreach ( $rows as $label => $value ) {
			$out .= '<tr><td style="font-family:' . self::FONT . ';padding:9px 0;border-bottom:1px solid #f1ecec;color:#8a8080;font-size:13px;width:38%;vertical-align:top;">' . esc_html( $label ) . '</td>'
				. '<td style="font-family:' . self::FONT . ';padding:9px 0;border-bottom:1px solid #f1ecec;color:#1d1515;font-size:14px;font-weight:bold;">' . wp_kses_post( $value ) . '</td></tr>';
		}
		return $out . '</table>';
	}

	public static function section( $title, $body_html, $class = '' ) {
		return '<div class="np-m-section ' . esc_attr( $class ) . '" style="font-family:' . self::FONT . ';border:1px solid #efe7e7;border-radius:12px;padding:16px 18px;margin:16px 0;background:#ffffff;">'
			. '<div style="font-size:14px;font-weight:bold;color:' . esc_attr( self::color() ) . ';margin:0 0 8px;">' . esc_html( $title ) . '</div>'
			. $body_html . '</div>';
	}

	public static function badge( $icon, $text, $fg, $bg ) {
		return '<div style="text-align:center;margin:0 0 18px;font-family:' . self::FONT . ';"><span style="display:inline-block;font-family:' . self::FONT . ';background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';border-radius:999px;padding:8px 18px;font-weight:bold;font-size:14px;">' . esc_html( $icon . ' ' . $text ) . '</span></div>';
	}

	public static function button( $url, $label, $secondary = false ) {
		$color = self::color();
		$style = $secondary
			? 'background:#ffffff;color:' . $color . ';border:1.5px solid ' . $color . ';'
			: 'background:' . $color . ';color:#ffffff;border:1.5px solid ' . $color . ';';
		return '<p style="margin:16px 0 4px;text-align:center;"><a class="np-m-btn" href="' . esc_url( $url ) . '" style="display:inline-block;font-family:' . self::FONT . ';' . $style . 'text-decoration:none;padding:12px 26px;border-radius:10px;font-weight:bold;font-size:14px;">' . esc_html( $label ) . '</a></p>';
	}
}

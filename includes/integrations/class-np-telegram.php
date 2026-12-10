<?php
/**
 * Telegram Bot API notifications (sendMessage).
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Telegram {

	/**
	 * @return array{success:bool,code?:string,message?:string,message_id?:string}
	 */
	public static function send( $chat_id, $html_text, $button_url = '' ) {
		$token = (string) NP_Settings::get( 'telegram_bot_token', '' );
		if ( '' === $token ) {
			return array(
				'success' => false,
				'code'    => 'not_configured',
				'message' => 'توکن ربات تلگرام تنظیم نشده است.',
			);
		}
		$payload = array(
			'chat_id'                  => (string) $chat_id,
			'text'                     => $html_text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);
		// Telegram only accepts public http(s) URLs for inline buttons.
		if ( $button_url && preg_match( '#^https://#', $button_url ) ) {
			$payload['reply_markup'] = wp_json_encode(
				array(
					'inline_keyboard' => array(
						array(
							array(
								'text' => 'مشاهده در پنل بررسی',
								'url'  => $button_url,
							),
						),
					),
				)
			);
		}
		$response = wp_remote_post(
			'https://api.telegram.org/bot' . $token . '/sendMessage',
			array(
				'timeout' => 8,
				'body'    => $payload,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'code'    => 'network',
				'message' => 'خطای شبکه در ارتباط با تلگرام: ' . str_replace( $token, '[TOKEN]', $response->get_error_message() ),
			);
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) || empty( $json['ok'] ) ) {
			$code = is_array( $json ) && isset( $json['error_code'] ) ? (string) $json['error_code'] : 'http_' . wp_remote_retrieve_response_code( $response );
			$desc = is_array( $json ) && isset( $json['description'] ) ? sanitize_text_field( $json['description'] ) : 'پاسخ نامعتبر';
			return array(
				'success' => false,
				'code'    => $code,
				'message' => 'تلگرام پیام را نپذیرفت: ' . str_replace( $token, '[TOKEN]', $desc ),
			);
		}
		return array(
			'success'    => true,
			'message_id' => isset( $json['result']['message_id'] ) ? (string) $json['result']['message_id'] : '',
		);
	}

	public static function esc( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}

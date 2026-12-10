<?php
/**
 * Notification orchestration (Telegram, Kavenegar SMS, email) with delivery records
 * and safe retries. Notifications never change receipt or order state.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Notifier {

	/* ------------------------------------------------------------ Events */

	public static function on_submitted( $receipt_id ) {
		self::send_telegram( $receipt_id );
		self::send_email( $receipt_id, 'submitted' );
	}

	public static function on_decision( $receipt_id, $event ) {
		self::send_sms( $receipt_id, $event );
		self::send_email( $receipt_id, $event );
	}

	/**
	 * Retry a failed notification record. Re-sends the same channel/event only.
	 *
	 * @return array|WP_Error result
	 */
	public static function retry( $notification_id ) {
		$n = NP_Repository::get_notification( $notification_id );
		if ( ! $n ) {
			return new WP_Error( 'np_not_found', 'رکورد اعلان پیدا نشد.' );
		}
		if ( 'sent' === $n['status'] ) {
			return new WP_Error( 'np_sent', 'این اعلان قبلاً با موفقیت ارسال شده است.' );
		}
		if ( ! NP_Rate_Limiter::hit( 'retry|' . $notification_id, 5, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'np_rate', 'تعداد تلاش‌های مجدد بیش از حد است؛ چند دقیقه بعد تلاش کنید.' );
		}
		$receipt_id = (int) $n['receipt_id'];
		switch ( $n['channel'] ) {
			case 'sms':
				$result = self::sms_result( $receipt_id, $n['event'] );
				break;
			case 'email':
				$result = self::email_result( $receipt_id, $n['event'] );
				break;
			case 'telegram':
				$result = self::telegram_one( $receipt_id, $n['recipient'] );
				break;
			default:
				return new WP_Error( 'np_channel', 'کانال اعلان نامعتبر است.' );
		}
		NP_Repository::update_notification( $notification_id, $result );
		NP_Repository::audit( $receipt_id, 'notify_retry', null, array( 'channel' => $n['channel'], 'success' => ! empty( $result['success'] ) ), 'ارسال مجدد اعلان.' );
		return $result;
	}

	/* ------------------------------------------------------------ Context */

	/** Values that Kavenegar tokens and templates may reference. */
	public static function context( $receipt_id ) {
		$r     = NP_Repository::get( $receipt_id );
		$items = NP_Repository::items( $receipt_id );
		$user  = ! empty( $r['user_id'] ) ? get_userdata( (int) $r['user_id'] ) : null;
		$names = wp_list_pluck( $items, 'product_name' );
		$pass  = NP_Crypto::decrypt( $r['password_enc'] ?? null );
		return array(
			'receipt'       => $r,
			'items'         => $items,
			'user'          => $user,
			'receipt_uid'   => $r['receipt_uid'],
			'first_name'    => $r['first_name'],
			'last_name'     => $r['last_name'],
			'full_name'     => trim( $r['first_name'] . ' ' . $r['last_name'] ),
			'phone'         => (string) $r['phone'],
			'email'         => $user ? $user->user_email : (string) $r['email'],
			'password'      => null === $pass ? '' : $pass,
			'amount'        => (string) (int) $r['amount_toman'],
			'amount_fmt'    => NP_Format::toman( $r['amount_toman'] ),
			'order_id'      => $r['order_id'] ? (string) $r['order_id'] : '',
			'product_names' => implode( ' ', $names ),
			'course_names'  => implode( '، ', $names ),
			'course_name'   => $names ? (string) $names[0] : '',
			'username'      => $user ? $user->user_login : '',
			'site_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'reject_reason' => (string) $r['reject_reason_customer'], // Email only; never an SMS token.
			'reject_code'   => NP_Reject_Link::code_for( $r ),
			'reject_link'   => NP_Reject_Link::url( NP_Reject_Link::code_for( $r ) ),
			'submit_date'   => NP_Validator::normalize_digits( NP_Format::jdate( $r['submitted_at'], false ) ),
			'custom_text'   => (string) NP_Settings::get( 'kavenegar_custom_text', '' ),
			'login_url'     => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url(),
			'access_link'   => (string) NP_Settings::get( 'access_tutorial_url', '' ),
		);
	}

	/** Placeholders usable in the email «course access guide» HTML. */
	public static function email_placeholders() {
		return array(
			'first_name'   => 'نام',
			'last_name'    => 'نام خانوادگی',
			'full_name'    => 'نام کامل',
			'phone'        => 'موبایل',
			'email'        => 'ایمیل حساب',
			'username'     => 'نام کاربری',
			'password'     => 'رمز عبور',
			'course_name'  => 'نام دوره فعال‌شده',
			'course_names' => 'نام همه دوره‌ها',
			'order_id'     => 'شماره سفارش',
			'amount_fmt'   => 'مبلغ',
			'receipt_uid'  => 'شناسه رسید',
			'login_url'    => 'لینک ورود',
			'access_link'  => 'لینک آموزش دسترسی',
			'site_name'    => 'نام سایت',
		);
	}

	public static function fill_placeholders( $html, array $ctx ) {
		$map = array();
		foreach ( array_keys( self::email_placeholders() ) as $k ) {
			$map[ '{' . $k . '}' ] = esc_html( (string) ( $ctx[ $k ] ?? '' ) );
		}
		return strtr( (string) $html, $map );
	}

	public static function build_tokens( array $ctx, array $map ) {
		$tokens = array();
		foreach ( NP_Settings::TOKEN_NAMES as $tn ) {
			$src = $map[ $tn ] ?? '';
			if ( '' !== $src && isset( $ctx[ $src ] ) && is_scalar( $ctx[ $src ] ) ) {
				$tokens[ $tn ] = NP_Kavenegar::sanitize_token( $tn, $ctx[ $src ] );
			}
		}
		// The required "token" must never be empty: fall back to the receipt ID.
		if ( empty( $tokens['token'] ) ) {
			$tokens['token'] = $ctx['receipt_uid'];
		}
		return $tokens;
	}

	/* ------------------------------------------------------------ SMS */

	private static function send_sms( $receipt_id, $event ) {
		$r = NP_Repository::get( $receipt_id );
		if ( ! $r ) {
			return;
		}
		$result = self::sms_result( $receipt_id, $event );
		NP_Repository::log_notification( $receipt_id, 'sms', $event, $r['phone'] ? NP_Format::mask_phone( $r['phone'] ) : '-', $result );
	}

	private static function sms_result( $receipt_id, $event ) {
		$r = NP_Repository::get( $receipt_id );
		if ( ! NP_Settings::get( 'sms_enabled' ) ) {
			return array( 'skipped' => true, 'success' => false, 'code' => 'disabled', 'message' => 'ارسال پیامک در تنظیمات غیرفعال است.' );
		}
		if ( ! $r['phone'] || ! NP_Validator::is_valid_mobile( $r['phone'] ) ) {
			return array( 'skipped' => true, 'success' => false, 'code' => 'no_phone', 'message' => 'مشتری شماره موبایل ندارد؛ اطلاع‌رسانی از طریق ایمیل انجام می‌شود.' );
		}
		$template = 'approved' === $event ? NP_Settings::get( 'kavenegar_approve_tpl' ) : NP_Settings::get( 'kavenegar_reject_tpl' );
		$map      = 'approved' === $event ? NP_Settings::get( 'kavenegar_tokens_approve' ) : NP_Settings::get( 'kavenegar_tokens_reject' );
		$tokens   = self::build_tokens( self::context( $receipt_id ), (array) $map );
		return NP_Kavenegar::lookup( $r['phone'], (string) $template, $tokens );
	}

	/* ------------------------------------------------------------ Telegram */

	private static function send_telegram( $receipt_id ) {
		if ( ! NP_Settings::get( 'telegram_enabled' ) ) {
			return;
		}
		foreach ( NP_Settings::telegram_chat_ids() as $chat_id ) {
			$result = self::telegram_one( $receipt_id, $chat_id );
			NP_Repository::log_notification( $receipt_id, 'telegram', 'submitted', $chat_id, $result );
		}
	}

	public static function telegram_message( $receipt_id ) {
		$ctx    = self::context( $receipt_id );
		$r      = $ctx['receipt'];
		$e      = array( 'NP_Telegram', 'esc' );
		$url    = NP_Settings::portal_url( $r['receipt_uid'] );
		$lines  = array();
		$lines[] = '🧾 <b>رسید پرداخت جدید ثبت شد</b>';
		$lines[] = '';
		$lines[] = '🔖 <b>شناسه رسید:</b> <code>' . $e( $r['receipt_uid'] ) . '</code>';
		$lines[] = '👤 <b>مشتری:</b> ' . $e( $ctx['full_name'] ) . ( $r['is_overseas'] ? ' 🌍 <i>(خارج از کشور)</i>' : '' );
		if ( $r['phone'] ) {
			$lines[] = '📱 <b>موبایل:</b> <code>' . $e( $r['phone'] ) . '</code>';
		}
		if ( $r['email'] ) {
			$lines[] = '📧 <b>ایمیل:</b> <code>' . $e( $r['email'] ) . '</code>';
		}
		$lines[] = '💰 <b>مبلغ:</b> <code>' . $e( number_format( (int) $r['amount_toman'] ) ) . '</code> تومان';
		foreach ( $ctx['items'] as $it ) {
			$lines[] = '📚 <b>دوره:</b> ' . $e( $it['product_name'] ) . ' | <i>' . $e( NP_Format::toman( $it['allocated_toman'] ) ) . '</i>';
		}
		$lines[] = '🕒 <b>زمان ثبت:</b> ' . $e( NP_Format::jdate( $r['submitted_at'] ) );
		$lines[] = '';
		$lines[] = '✅ <a href="' . $e( $url ) . '"><b>بررسی و تأیید این رسید</b></a>';
		$lines[] = '🗂 <a href="' . $e( NP_Settings::portal_url() ) . '">مشاهده همه رسیدهای در انتظار</a>';
		$lines[] = '🔐 <i>ورود به پنل نیازمند نام کاربری و رمز عبور است.</i>';
		return array( implode( "\n", $lines ), $url );
	}

	private static function telegram_one( $receipt_id, $chat_id ) {
		list( $text, $url ) = self::telegram_message( $receipt_id );
		return NP_Telegram::send( $chat_id, $text, $url );
	}

	/* ------------------------------------------------------------ Email */

	private static function send_email( $receipt_id, $event ) {
		$r = NP_Repository::get( $receipt_id );
		if ( ! $r ) {
			return;
		}
		$result = self::email_result( $receipt_id, $event );
		$to     = self::email_recipient( $r );
		NP_Repository::log_notification( $receipt_id, 'email', $event, $to ? $to : '-', $result );
	}

	private static function email_recipient( array $r ) {
		if ( $r['email'] ) {
			return $r['email'];
		}
		if ( ! empty( $r['user_id'] ) ) {
			$u = get_userdata( (int) $r['user_id'] );
			if ( $u && ! NP_Accounts::is_fallback_email( $u->user_email ) ) {
				return $u->user_email;
			}
		}
		return '';
	}

	private static function email_result( $receipt_id, $event ) {
		if ( ! NP_Settings::get( 'email_enabled' ) ) {
			return array( 'skipped' => true, 'success' => false, 'code' => 'disabled', 'message' => 'ارسال ایمیل در تنظیمات غیرفعال است.' );
		}
		$ctx = self::context( $receipt_id );
		$r   = $ctx['receipt'];
		$to  = self::email_recipient( $r );
		if ( '' === $to ) {
			return array( 'skipped' => true, 'success' => false, 'code' => 'no_email', 'message' => 'مشتری ایمیل واقعی ندارد (فقط ایمیل جایگزین ساخته شده است).' );
		}
		list( $subject, $html ) = self::email_content( $ctx, $event );
		return NP_Mailer::send( $to, $subject, $html );
	}

	public static function email_content( array $ctx, $event ) {
		$r    = $ctx['receipt'];
		$name = esc_html( $ctx['full_name'] );
		$courses = '';
		foreach ( $ctx['items'] as $it ) {
			$courses .= '<tr><td class="np-m-course">🎓 ' . esc_html( $it['product_name'] ) . '</td><td class="np-m-amount" style="text-align:left;white-space:nowrap;">' . esc_html( NP_Format::toman( $it['allocated_toman'] ) ) . '</td></tr>';
		}
		$courses = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="np-m-courses">' . $courses . '</table>';
		$receipt_rows = array(
			'شناسه رسید' => '<span dir="ltr">' . esc_html( $r['receipt_uid'] ) . '</span>',
			'مبلغ واریزی' => esc_html( NP_Format::toman( $r['amount_toman'] ) ),
			'تاریخ ثبت'   => esc_html( NP_Format::jdate( $r['submitted_at'] ) ),
		);

		if ( 'submitted' === $event ) {
			$subject = 'رسید پرداخت شما ثبت شد';
			$html    = NP_Mailer::badge( '⏳', 'در انتظار بررسی واحد مالی', '#9a6700', '#fff6e0' )
				. '<p class="np-m-lead">' . $name . ' عزیز، سلام 🌸</p>'
				. '<p>رسید شما با موفقیت ثبت شد و برای واحد مالی ارسال گردید. پس از بررسی و تأیید پرداخت، اطلاعات نحوه مشاهده دوره و دسترسی به آن از طریق پیامک و ایمیل برای شما ارسال خواهد شد.</p>'
				. NP_Mailer::section( 'دوره‌های انتخابی', $courses )
				. NP_Mailer::section( 'جزئیات رسید', NP_Mailer::rows( $receipt_rows ) )
				. '<p class="np-m-muted">لطفاً پیامک‌ها و ایمیل‌های خود را، حتی پوشه Spam، بررسی کنید.</p>';
			return array( $subject, $html );
		}

		if ( 'approved' === $event ) {
			$subject = 'اطلاعات دسترسی به دوره';
			$order   = $r['order_id'] && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $r['order_id'] ) : null;
			$login   = array();
			if ( $ctx['user'] ) {
				$login['نام کاربری'] = '<span dir="ltr" class="np-m-code">' . esc_html( $ctx['user']->user_login ) . '</span>';
				$login['ایمیل']      = '<span dir="ltr" class="np-m-code">' . esc_html( $ctx['user']->user_email ) . '</span>';
			}
			if ( '' !== $ctx['password'] ) {
				$login['رمز عبور'] = '<span dir="ltr" class="np-m-code">' . esc_html( $ctx['password'] ) . '</span>';
			} else {
				$login['رمز عبور'] = 'همان رمزی که هنگام ثبت رسید انتخاب کرده‌اید';
			}
			$order_rows = $receipt_rows;
			if ( $order ) {
				$order_rows = array( 'شماره سفارش' => '<span dir="ltr">#' . esc_html( $order->get_order_number() ) . '</span>' ) + $order_rows;
				$order_rows['مبلغ پرداختی'] = wp_kses_post( $order->get_formatted_order_total() );
			}
			$guide = self::fill_placeholders( (string) NP_Settings::get( 'course_access_text', '' ), $ctx );
			$guide_block = '<div class="np-m-guide">' . $guide . '</div>';
			if ( '' !== $ctx['access_link'] ) {
				$guide_block .= NP_Mailer::button( $ctx['access_link'], '📘 مشاهده آموزش دسترسی به دوره', true );
			}
			$html = NP_Mailer::badge( '✅', 'پرداخت شما تأیید شد', '#1f7a4d', '#e8f5ee' )
				. '<p class="np-m-lead">' . $name . ' عزیز، سلام 🌸</p>'
				. '<p>پرداخت شما توسط واحد مالی بررسی و <b>تأیید</b> شد و دوره‌های زیر به حساب کاربری شما اضافه گردید. از همراهی شما سپاسگزاریم.</p>'
				. NP_Mailer::section( 'دوره‌های فعال‌شده', $courses )
				. NP_Mailer::section( '🔐 اطلاعات ورود به حساب کاربری', NP_Mailer::rows( $login ) . NP_Mailer::button( $ctx['login_url'], 'ورود به حساب کاربری' ), 'np-m-login' )
				. NP_Mailer::section( '📘 راهنمای دسترسی به دوره', $guide_block, 'np-m-access' )
				. NP_Mailer::section( 'جزئیات سفارش', NP_Mailer::rows( $order_rows ) )
				. '<p class="np-m-muted">برای امنیت بیشتر، پس از اولین ورود می‌توانید رمز عبور خود را از بخش حساب کاربری تغییر دهید.</p>';
			return array( $subject, $html );
		}

		$subject = 'نتیجه بررسی رسید پرداخت';
		$reason  = (string) $r['reject_reason_customer'];
		$html    = NP_Mailer::badge( '⚠️', 'رسید شما تأیید نشد', '#b3261e', '#fdecea' )
			. '<p class="np-m-lead">' . $name . ' عزیز، سلام</p>'
			. '<p>متأسفانه رسید پرداخت شما پس از بررسی توسط واحد مالی <b>تأیید نشد</b>.</p>'
			. ( '' !== $reason ? NP_Mailer::section( 'توضیحات واحد مالی', '<p>' . nl2br( esc_html( $reason ) ) . '</p>' ) : '' )
			. NP_Mailer::section( 'جزئیات رسید', NP_Mailer::rows( $receipt_rows ) . $courses )
			. ( '' !== ( $ctx['reject_link'] ?? '' ) ? NP_Mailer::button( $ctx['reject_link'], 'مشاهده جزئیات و ثبت دوباره رسید' ) : NP_Mailer::button( NP_Standalone::url(), 'ثبت دوباره رسید' ) )
			. ( '' !== NP_Reject_Link::support_url() ? NP_Mailer::button( NP_Reject_Link::support_url(), 'تماس با پشتیبانی', true ) : '' )
			. '<p>در صورت نیاز به راهنمایی، با پشتیبانی تماس بگیرید و شناسه رسید را اعلام کنید.</p>';
		return array( $subject, $html );
	}

	/* ------------------------------------------------------------ Admin tests */

	public static function test_sms( $event ) {
		$receptor = (string) NP_Settings::get( 'kavenegar_test_receptor', '' );
		if ( ! $receptor ) {
			return array( 'success' => false, 'message' => 'ابتدا شماره گیرنده تست را ذخیره کنید.' );
		}
		$template = 'approved' === $event ? NP_Settings::get( 'kavenegar_approve_tpl' ) : NP_Settings::get( 'kavenegar_reject_tpl' );
		$map      = 'approved' === $event ? NP_Settings::get( 'kavenegar_tokens_approve' ) : NP_Settings::get( 'kavenegar_tokens_reject' );
		$ctx      = array(
			'receipt_uid'   => 'NPTEST123',
			'first_name'    => 'هنرجو',
			'last_name'     => 'آزمایشی',
			'full_name'     => 'هنرجو آزمایشی',
			'amount'        => '1000000',
			'order_id'      => '1001',
			'product_names' => 'دوره آزمایشی',
			'username'      => $receptor,
			'site_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'reject_code'   => NP_Reject_Link::generate(),
			'submit_date'   => NP_Validator::normalize_digits( NP_Format::jdate( NP_Format::now_utc(), false ) ),
			'custom_text'   => (string) NP_Settings::get( 'kavenegar_custom_text', '' ),
			'phone'         => $receptor,
			'email'         => 'student@example.com',
			'password'      => 'Test12345678',
			'course_name'   => 'دوره آزمایشی',
		);
		$result   = NP_Kavenegar::lookup( $receptor, (string) $template, self::build_tokens( $ctx, (array) $map ) );
		NP_Repository::log_notification( 0, 'sms', 'test_' . $event, NP_Format::mask_phone( $receptor ), $result );
		return $result;
	}

	public static function test_telegram() {
		$ids = NP_Settings::telegram_chat_ids();
		if ( ! $ids ) {
			return array( 'success' => false, 'message' => 'هیچ شناسه کاربری تلگرام ثبت نشده است.' );
		}
		$ok  = 0;
		$err = array();
		foreach ( $ids as $id ) {
			$res = NP_Telegram::send( $id, '✅ <b>پیام آزمایشی نغمه‌پرداخت</b>' . "\nاتصال ربات به درستی برقرار است." );
			NP_Repository::log_notification( 0, 'telegram', 'test', $id, $res );
			if ( $res['success'] ) {
				$ok++;
			} else {
				$err[] = $id . ': ' . $res['message'];
			}
		}
		return array(
			'success' => 0 === count( $err ),
			'message' => sprintf( '%d پیام موفق.', $ok ) . ( $err ? ' خطاها: ' . implode( ' | ', $err ) : '' ),
		);
	}
}

<?php
/**
 * Bank card (customer form + live theme preview in settings). Variables: $bank, optional $np_theme.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;
$np_theme = isset( $np_theme ) && array_key_exists( $np_theme, NP_Settings::card_themes() ) ? $np_theme : (string) NP_Settings::get( 'card_theme', 'burgundy' );
$np_theme = array_key_exists( $np_theme, NP_Settings::card_themes() ) ? $np_theme : 'burgundy';
?>
	<section class="np-bankcard np-bankcard--<?php echo esc_attr( $np_theme ); ?>" data-theme="<?php echo esc_attr( $np_theme ); ?>" aria-label="اطلاعات حساب مقصد" data-mode="<?php echo ! empty( $bank['both'] ) ? 'both' : 'card'; ?>">
		<span class="np-bankcard__deco" aria-hidden="true"></span>
		<span class="np-bankcard__shine" aria-hidden="true"></span>
		<div class="np-bankcard__top">
			<div class="np-bankcard__bank">
				<?php if ( $bank['logo'] ) : ?>
					<img class="np-bankcard__logo" src="<?php echo esc_url( $bank['logo'] ); ?>" alt="<?php echo esc_attr( $bank['name'] ); ?>" loading="lazy">
				<?php endif; ?>
				<span class="np-bankcard__bankname"><?php echo esc_html( $bank['name'] ? $bank['name'] : 'حساب بانکی' ); ?></span>
			</div>
			<span class="np-bankcard__chip" aria-hidden="true"></span>
		</div>

		<?php if ( ! empty( $bank['both'] ) ) : ?>
		<div class="np-bankcard__number np-bankcard__number--pair">
			<div class="np-bankcard__digits" dir="ltr" data-np-copy-source="<?php echo esc_attr( $bank['card'] ); ?>" data-np-source="card"><?php echo NP_Card_Digits::svg( NP_Form::format_card( $bank['card'] ), 'شماره کارت ' . $bank['card'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?></div>
			<div class="np-bankcard__digits np-bankcard__digits--iban" dir="ltr" data-np-copy-source="<?php echo esc_attr( $bank['iban'] ); ?>" data-np-source="iban"><?php echo NP_Card_Digits::svg( NP_Form::format_iban( $bank['iban'] ), 'شماره شبا ' . $bank['iban'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		</div>
		<?php else : ?>
		<div class="np-bankcard__number" data-np-card-view>
			<div class="np-bankcard__digits" dir="ltr" data-np-copy-source="<?php echo esc_attr( $bank['card'] ); ?>"><?php echo NP_Card_Digits::svg( NP_Form::format_card( $bank['card'] ), 'شماره کارت ' . $bank['card'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?></div>
		</div>
		<div class="np-bankcard__number" data-np-iban-view hidden>
			<div class="np-bankcard__digits np-bankcard__digits--iban" dir="ltr" data-np-copy-source="<?php echo esc_attr( $bank['iban'] ); ?>"><?php echo NP_Card_Digits::svg( NP_Form::format_iban( $bank['iban'] ), 'شماره شبا ' . $bank['iban'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		</div>
		<?php endif; ?>

		<div class="np-bankcard__bottom">
			<div>
				<span class="np-bankcard__label">به نام</span>
				<div class="np-bankcard__holder"><?php echo esc_html( $bank['holder'] ); ?></div>
			</div>
			<?php if ( ! empty( $bank['both'] ) ) : ?>
			<div class="np-copy-group">
				<button type="button" class="np-copy" data-np-copy-target="card" aria-live="polite">
					<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M16 1H6a2 2 0 0 0-2 2v12h2V3h10V1Zm3 4H10a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Zm0 16H10V7h9v14Z"/></svg>
					<span data-np-copy-label>کپی شماره کارت</span>
				</button>
				<button type="button" class="np-copy" data-np-copy-target="iban" aria-live="polite">
					<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M16 1H6a2 2 0 0 0-2 2v12h2V3h10V1Zm3 4H10a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Zm0 16H10V7h9v14Z"/></svg>
					<span data-np-copy-label>کپی شبا</span>
				</button>
			</div>
			<?php else : ?>
			<button type="button" class="np-copy" data-np-copy aria-live="polite">
				<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M16 1H6a2 2 0 0 0-2 2v12h2V3h10V1Zm3 4H10a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Zm0 16H10V7h9v14Z"/></svg>
				<span data-np-copy-label>کپی شماره کارت</span>
			</button>
			<?php endif; ?>
		</div>
	</section>

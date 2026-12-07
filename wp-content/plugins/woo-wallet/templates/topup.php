<?php
/**
 * The Template for displaying wallet topup form.
 *
 * This template can be overridden by copying it to yourtheme/woo-wallet/topup.php.
 *
 * @author  Subrata Mal
 * @version 1.5.15
 * @package StandaleneTech
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$min_amount      = (float) woo_wallet()->settings_api->get_option( 'min_topup_amount', '_wallet_settings_general', 0 );
$max_amount_raw  = woo_wallet()->settings_api->get_option( 'max_topup_amount', '_wallet_settings_general', '' );
$max_amount_num  = ( '' !== $max_amount_raw && is_numeric( $max_amount_raw ) ) ? (float) $max_amount_raw : 0.0;
$active_currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( (string) get_woocommerce_currency_symbol( $active_currency ), ENT_QUOTES, 'UTF-8' ) : '$';
$decimals        = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
$input_step      = $decimals > 0 ? '0.' . str_repeat( '0', max( 0, $decimals - 1 ) ) . '1' : '1';
$effective_min   = $min_amount > 0 ? $min_amount : ( $decimals > 0 ? 1 : 1000 );

$default_presets = in_array( strtoupper( $active_currency ), array( 'VND' ), true )
	? array( 50000, 100000, 200000, 500000, 1000000 )
	: ( in_array( strtoupper( $active_currency ), array( 'JPY', 'KRW' ), true )
		? array( 1000, 2000, 5000, 10000, 20000 )
		: array( 10, 20, 50, 100, 200 ) );

$preset_amounts = (array) apply_filters( 'woo_wallet_topup_preset_amounts', $default_presets, $active_currency );
$preset_amounts = array_values(
	array_filter(
		array_map( 'floatval', $preset_amounts ),
		static function ( $val ) use ( $min_amount, $max_amount_num ) {
			if ( $val <= 0 ) {
				return false;
			}
			if ( $min_amount > 0 && $val < $min_amount ) {
				return false;
			}
			if ( $max_amount_num > 0 && $val > $max_amount_num ) {
				return false;
			}
			return true;
		}
	)
);
?>
<!-- Top Up Form -->
<div class="woo-wallet-form-wrapper woo-wallet-topup-card">
	<div class="woo-wallet-topup-head">
		<h3 class="woo-wallet-section-title"><?php esc_html_e( 'Wallet Topup', 'woo-wallet' ); ?></h3>
		<p class="woo-wallet-topup-subtitle"><?php esc_html_e( 'Choose a quick deposit amount or enter a custom amount to fund your wallet.', 'woo-wallet' ); ?></p>
	</div>

	<form method="post" action="" class="woo-wallet-topup-form">
		<?php if ( ! empty( $preset_amounts ) ) : ?>
			<div class="woo-wallet-preset-group" role="group" aria-label="<?php esc_attr_e( 'Quick deposit amounts', 'woo-wallet' ); ?>">
				<?php foreach ( $preset_amounts as $preset ) : ?>
					<?php
					$preset_display = function_exists( 'wc_price' )
						? wp_strip_all_tags( wc_price( $preset, array( 'currency' => $active_currency, 'decimals' => 0 ) ) )
						: ( $currency_symbol . number_format_i18n( $preset, 0 ) );
					?>
					<button type="button" class="woo-wallet-preset-btn" data-amount="<?php echo esc_attr( (string) $preset ); ?>">
						<?php echo esc_html( html_entity_decode( $preset_display, ENT_QUOTES, 'UTF-8' ) ); ?>
					</button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<div class="woo-wallet-add-amount">
			<label for="woo_wallet_balance_to_add"><?php esc_html_e( 'Enter amount', 'woo-wallet' ); ?></label>
			<div class="woo-wallet-topup-input-row">
				<div class="woo-wallet-currency-field">
					<span class="woo-wallet-currency-prefix" aria-hidden="true"><?php echo esc_html( $currency_symbol ); ?></span>
					<input
						type="number"
						step="<?php echo esc_attr( $input_step ); ?>"
						min="<?php echo esc_attr( (string) $effective_min ); ?>"
						<?php if ( $max_amount_num > 0 ) : ?>max="<?php echo esc_attr( (string) $max_amount_num ); ?>"<?php endif; ?>
						name="woo_wallet_balance_to_add"
						id="woo_wallet_balance_to_add"
						class="woo-wallet-balance-to-add"
						required
						placeholder="<?php echo esc_attr( $decimals > 0 ? '0.00' : '0' ); ?>"
					/>
				</div>
				<?php wp_nonce_field( 'woo_wallet_topup', 'woo_wallet_topup' ); ?>
				<input type="submit" name="woo_add_to_wallet" class="woo-add-to-wallet" value="<?php esc_html_e( 'Add Funds', 'woo-wallet' ); ?>" />
			</div>
			<?php if ( $min_amount > 0 || $max_amount_num > 0 ) : ?>
				<p class="woo-wallet-topup-hint">
					<?php
					if ( $min_amount > 0 && $max_amount_num > 0 ) {
						printf(
							/* translators: 1: minimum topup amount, 2: maximum topup amount */
							esc_html__( 'Allowed deposit range: %1$s – %2$s', 'woo-wallet' ),
							wp_kses_post( wc_price( $min_amount, woo_wallet_wc_price_args() ) ),
							wp_kses_post( wc_price( $max_amount_num, woo_wallet_wc_price_args() ) )
						);
					} elseif ( $min_amount > 0 ) {
						printf(
							/* translators: %s: minimum topup amount */
							esc_html__( 'Minimum deposit: %s', 'woo-wallet' ),
							wp_kses_post( wc_price( $min_amount, woo_wallet_wc_price_args() ) )
						);
					} elseif ( $max_amount_num > 0 ) {
						printf(
							/* translators: %s: maximum topup amount */
							esc_html__( 'Maximum deposit: %s', 'woo-wallet' ),
							wp_kses_post( wc_price( $max_amount_num, woo_wallet_wc_price_args() ) )
						);
					}
					?>
				</p>
			<?php endif; ?>
		</div>
	</form>
</div>
<script>
(function () {
	var wrapper = document.querySelector('.woo-wallet-topup-card');
	if (!wrapper) return;
	var input = wrapper.querySelector('#woo_wallet_balance_to_add');
	var buttons = wrapper.querySelectorAll('.woo-wallet-preset-btn');
	if (!input || !buttons.length) return;

	function syncActive() {
		var val = parseFloat(input.value);
		buttons.forEach(function (btn) {
			var amt = parseFloat(btn.getAttribute('data-amount'));
			btn.classList.toggle('is-active', !isNaN(val) && Math.abs(val - amt) < 0.001);
		});
	}

	buttons.forEach(function (btn) {
		btn.addEventListener('click', function () {
			input.value = btn.getAttribute('data-amount') || '';
			syncActive();
			input.focus();
		});
	});

	input.addEventListener('input', syncActive);
})();
</script>

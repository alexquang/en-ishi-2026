<?php
/**
 * Built-in Direct Wallet Deposit payment gateway for TeraWallet top-up orders.
 *
 * Ensures users can complete a wallet deposit cleanly even when no external WooCommerce
 * card gateway has been manually configured yet (e.g. dev/sandbox environments or bank deposit flows),
 * while staying out of the way for non-wallet orders.
 *
 * @package StandaleneTech
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'WC_Payment_Gateway' ) && ! class_exists( 'Woo_Gateway_Wallet_Direct_Deposit' ) ) {

	class Woo_Gateway_Wallet_Direct_Deposit extends WC_Payment_Gateway {

		/**
		 * Guard against recursive `is_available()` checks when inspecting sibling gateways.
		 *
		 * @var bool
		 */
		private static $checking_siblings = false;

		/**
		 * Availability mode (`auto` | `always`).
		 *
		 * @var string
		 */
		public $availability_mode = 'auto';

		/**
		 * Settlement mode (`auto` | `instant` | `on_hold`).
		 *
		 * @var string
		 */
		public $settlement_mode = 'auto';

		/**
		 * Optional customer instructions shown on thank-you screen for on-hold deposits.
		 *
		 * @var string
		 */
		public $instructions = '';

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id                 = 'wallet_direct_deposit';
			$this->method_title       = __( 'Direct Wallet Deposit', 'woo-wallet' );
			$this->method_description = __( 'Dedicated payment method for TeraWallet top-up / deposit orders. In Auto mode, it automatically steps in whenever no external card gateway is configured, and credits sandbox/direct deposits immediately.', 'woo-wallet' );
			$this->has_fields         = false;
			$this->supports           = array( 'products' );

			$this->init_form_fields();
			$this->init_settings();

			$this->enabled           = $this->get_option( 'enabled', 'yes' );
			$this->title             = $this->get_option( 'title', __( 'Direct Wallet Deposit', 'woo-wallet' ) );
			$this->description       = $this->get_option( 'description', __( 'Confirm your deposit to add funds to your wallet balance.', 'woo-wallet' ) );
			$this->instructions      = $this->get_option( 'instructions', '' );
			$this->availability_mode = $this->get_option( 'availability_mode', 'auto' );
			$this->settlement_mode   = $this->get_option( 'settlement_mode', 'auto' );

			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
			add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		}

		/**
		 * Admin settings fields.
		 */
		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'           => array(
					'title'   => __( 'Enable/Disable', 'woo-wallet' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable Direct Wallet Deposit for wallet top-up orders', 'woo-wallet' ),
					'default' => 'yes',
				),
				'availability_mode' => array(
					'title'       => __( 'Checkout Visibility', 'woo-wallet' ),
					'type'        => 'select',
					'default'     => 'auto',
					'description' => __( 'Auto shows this method only when no external payment gateway (such as Stripe) is active, or Always to display alongside other gateways.', 'woo-wallet' ),
					'desc_tip'    => true,
					'options'     => array(
						'auto'   => __( 'Auto (fallback when no external gateway is active)', 'woo-wallet' ),
						'always' => __( 'Always show on Wallet Top-up Checkout', 'woo-wallet' ),
					),
				),
				'settlement_mode'   => array(
					'title'       => __( 'Deposit Settlement', 'woo-wallet' ),
					'type'        => 'select',
					'default'     => 'auto',
					'description' => __( 'Controls whether the deposit credits the user wallet immediately upon confirmation or waits in On-Hold for admin approval.', 'woo-wallet' ),
					'desc_tip'    => true,
					'options'     => array(
						'auto'    => __( 'Auto (instant credit in sandbox/dev or check mode; instant unless manual bank transfer)', 'woo-wallet' ),
						'instant' => __( 'Instant Credit (complete order & credit wallet immediately)', 'woo-wallet' ),
						'on_hold' => __( 'Manual Verification (place order On-Hold until admin completes)', 'woo-wallet' ),
					),
				),
				'title'             => array(
					'title'       => __( 'Title', 'woo-wallet' ),
					'type'        => 'text',
					'description' => __( 'Payment method title shown to the user at checkout.', 'woo-wallet' ),
					'default'     => __( 'Direct Wallet Deposit', 'woo-wallet' ),
					'desc_tip'    => true,
				),
				'description'       => array(
					'title'       => __( 'Description', 'woo-wallet' ),
					'type'        => 'textarea',
					'description' => __( 'Payment method description shown on Wallet Top-up Checkout.', 'woo-wallet' ),
					'default'     => __( 'Confirm your deposit to add funds directly to your wallet balance.', 'woo-wallet' ),
					'desc_tip'    => true,
				),
				'instructions'      => array(
					'title'       => __( 'Bank / Manual Instructions (Optional)', 'woo-wallet' ),
					'type'        => 'textarea',
					'description' => __( 'Displayed on the confirmation screen when Deposit Settlement is set to Manual Verification.', 'woo-wallet' ),
					'default'     => '',
					'desc_tip'    => true,
				),
			);
		}

		/**
		 * Determine whether the current checkout / order-pay request is a wallet top-up.
		 *
		 * @return bool
		 */
		protected function is_topup_context() {
			if ( function_exists( 'is_wallet_rechargeable_cart' ) && is_wallet_rechargeable_cart() ) {
				return true;
			}

			if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
				$order_id = absint( get_query_var( 'order-pay' ) );
				if ( $order_id > 0 && function_exists( 'wc_get_order' ) && function_exists( 'is_wallet_rechargeable_order' ) ) {
					$order = wc_get_order( $order_id );
					return $order && is_wallet_rechargeable_order( $order );
				}
			}

			return false;
		}

		/**
		 * Check if at least one other non-wallet payment gateway is enabled and available.
		 *
		 * @return bool
		 */
		protected function has_other_active_gateway() {
			if ( self::$checking_siblings || ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
				return false;
			}

			self::$checking_siblings = true;
			$found                   = false;

			try {
				$gateways = WC()->payment_gateways()->payment_gateways();
				if ( is_array( $gateways ) ) {
					foreach ( $gateways as $gid => $gateway ) {
						if ( ! is_object( $gateway ) || in_array( $gid, array( 'wallet', $this->id ), true ) ) {
							continue;
						}
						if ( 'yes' === ( $gateway->enabled ?? 'no' ) && method_exists( $gateway, 'is_available' ) && $gateway->is_available() ) {
							$found = true;
							break;
						}
					}
				}
			} finally {
				self::$checking_siblings = false;
			}

			return $found;
		}

		/**
		 * Gateway availability check.
		 *
		 * @return bool
		 */
		public function is_available() {
			if ( 'yes' !== $this->enabled ) {
				return false;
			}

			if ( is_admin() && ! wp_doing_ajax() ) {
				return parent::is_available();
			}

			if ( ! $this->is_topup_context() ) {
				return false;
			}

			if ( 'auto' === $this->availability_mode && $this->has_other_active_gateway() ) {
				return false;
			}

			return parent::is_available();
		}

		/**
		 * Determine whether this deposit should settle & credit immediately.
		 *
		 * @param WC_Order $order Order object.
		 * @return bool
		 */
		protected function should_settle_instantly( $order ) {
			if ( 'instant' === $this->settlement_mode ) {
				return true;
			}
			if ( 'on_hold' === $this->settlement_mode ) {
				return false;
			}

			// Auto mode: credit immediately unless instructions were explicitly configured for manual bank verification on a live production gateway.
			$pmpro_env     = (string) get_option( 'pmpro_gateway_environment', 'sandbox' );
			$pmpro_gateway = (string) get_option( 'pmpro_gateway', '' );
			$host          = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
			$is_dev_host   = ( 0 === strpos( $host, 'dev.' ) || 0 === strpos( $host, 'staging.' ) || false !== strpos( $host, 'localhost' ) );

			if ( $is_dev_host || 'live' !== $pmpro_env || 'check' === $pmpro_gateway || '' === trim( (string) $this->instructions ) ) {
				return (bool) apply_filters( 'woo_wallet_direct_deposit_instant_settle', true, $order, $this );
			}

			return (bool) apply_filters( 'woo_wallet_direct_deposit_instant_settle', false, $order, $this );
		}

		/**
		 * Process the wallet deposit order.
		 *
		 * @param int $order_id Order ID.
		 * @return array
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				wc_add_notice( __( 'Unable to locate deposit order. Please try again.', 'woo-wallet' ), 'error' );
				return array( 'result' => 'failure' );
			}

			if ( $this->should_settle_instantly( $order ) ) {
				$order->payment_complete();
				$order->add_order_note( __( 'Wallet deposit confirmed and credited via Direct Wallet Deposit.', 'woo-wallet' ) );
				if ( 'completed' !== $order->get_status() ) {
					$order->update_status( 'completed', __( 'Wallet top-up order completed automatically.', 'woo-wallet' ) );
				}
			} else {
				$order->update_status( 'on-hold', __( 'Awaiting manual wallet deposit verification.', 'woo-wallet' ) );
			}

			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->empty_cart();
			}

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}

		/**
		 * Print optional manual deposit instructions on Order Received page.
		 *
		 * @param int $order_id Order ID.
		 */
		public function thankyou_page( $order_id ) {
			if ( ! empty( $this->instructions ) ) {
				$order = wc_get_order( $order_id );
				if ( $order && 'on-hold' === $order->get_status() ) {
					echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) );
				}
			}
		}
	}
}

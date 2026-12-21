<?php
/**
 * TonPay Direct TON WooCommerce Payment Gateway.
 *
 * @package TonPay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TonPay_Gateway_TON extends WC_Payment_Gateway {

	/**
	 * Merchant TON wallet address.
	 *
	 * @var string
	 */
	public $wallet_address = '';

	/**
	 * Network: mainnet or testnet.
	 *
	 * @var string
	 */
	public $network = 'mainnet';

	/**
	 * Optional TonCenter API key.
	 *
	 * @var string
	 */
	public $api_key = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'tonpay_ton';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'TonPay — Direct TON Payment', 'tonpay-for-woocommerce' );
		$this->method_description = __( 'Accept direct TON (The Open Network) payments to your wallet with 0% fees and automatic on-chain verification.', 'tonpay-for-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title          = $this->get_option( 'title', __( 'Pay with TON (The Open Network)', 'tonpay-for-woocommerce' ) );
		$this->description    = $this->get_option( 'description', __( 'Pay directly from Tonkeeper, MyTonWallet, or any TON wallet. 0% middleman fees.', 'tonpay-for-woocommerce' ) );
		$this->enabled        = $this->get_option( 'enabled', 'no' );
		$this->wallet_address = trim( (string) $this->get_option( 'wallet_address', '' ) );
		$this->network        = $this->get_option( 'network', 'mainnet' );
		$this->api_key        = trim( (string) $this->get_option( 'api_key', '' ) );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'wp_ajax_tonpay_verify_payment', array( $this, 'ajax_verify_payment' ) );
		add_action( 'wp_ajax_nopriv_tonpay_verify_payment', array( $this, 'ajax_verify_payment' ) );
	}

	/**
	 * Initialize gateway settings form fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'        => array(
				'title'   => __( 'Enable/Disable', 'tonpay-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Direct TON Payments', 'tonpay-for-woocommerce' ),
				'default' => 'no',
			),
			'title'          => array(
				'title'       => __( 'Title', 'tonpay-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Payment method title shown to customers at checkout.', 'tonpay-for-woocommerce' ),
				'default'     => __( 'Pay with TON (The Open Network)', 'tonpay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'    => array(
				'title'       => __( 'Description', 'tonpay-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description shown to customers at checkout.', 'tonpay-for-woocommerce' ),
				'default'     => __( 'Pay directly from Tonkeeper, Telegram Wallet, or any TON wallet. Instant on-chain verification.', 'tonpay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'wallet_address' => array(
				'title'       => __( 'Your TON Wallet Address', 'tonpay-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Enter your non-custodial TON wallet address (starts with UQ or EQ). Funds go directly to this address.', 'tonpay-for-woocommerce' ),
				'placeholder' => 'UQCzrVBRFj3-FarbVaX-o2_771NVYJM0P9wmvLSLjtatIyGH',
				'desc_tip'    => true,
			),
			'network'        => array(
				'title'       => __( 'Network', 'tonpay-for-woocommerce' ),
				'type'        => 'select',
				'default'     => 'mainnet',
				'options'     => array(
					'mainnet' => __( 'Mainnet (Live Payments)', 'tonpay-for-woocommerce' ),
					'testnet' => __( 'Testnet (For Testing)', 'tonpay-for-woocommerce' ),
				),
				'description' => __( 'Use Mainnet for real payments or Testnet for testing.', 'tonpay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'api_key'        => array(
				'title'       => __( 'TonCenter API Key (Optional)', 'tonpay-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Optional free API key from @tonapibot for higher rate limits on busy stores.', 'tonpay-for-woocommerce' ),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Check if gateway is available for use.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( 'yes' !== $this->enabled || empty( $this->wallet_address ) ) {
			return false;
		}
		return parent::is_available();
	}

	/**
	 * Process the payment and redirect to thank-you payment page.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Order not found.', 'tonpay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$total    = (float) $order->get_total();
		$currency = $order->get_currency();

		$ton_amount = TonPay_API::convert_to_ton( $total, $currency );
		if ( is_wp_error( $ton_amount ) ) {
			wc_add_notice( $ton_amount->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		$nanotons = TonPay_API::to_nanotons( $ton_amount );
		$memo     = $order->get_meta( '_tonpay_memo' );
		if ( empty( $memo ) ) {
			$memo = 'TONPAY-' . $order_id . '-' . strtoupper( substr( wp_generate_password( 6, false, false ), 0, 4 ) );
		}

		$order->update_meta_data( '_tonpay_amount', (string) $ton_amount );
		$order->update_meta_data( '_tonpay_nanotons', $nanotons );
		$order->update_meta_data( '_tonpay_memo', $memo );
		$order->update_meta_data( '_tonpay_network', $this->network );
		$order->update_meta_data( '_tonpay_created_at', (string) time() );
		$order->update_status( 'pending', __( 'Awaiting direct TON payment.', 'tonpay-for-woocommerce' ) );
		$order->save();

		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Render payment instructions & live verifier on Thank You page.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		wp_enqueue_style( 'tonpay-checkout', TONPAY_PLUGIN_URL . 'assets/css/tonpay-checkout.css', array(), TONPAY_VERSION );

		if ( $order->is_paid() ) {
			$tx_hash      = $order->get_meta( '_tonpay_tx_hash' );
			$network      = $order->get_meta( '_tonpay_network' );
			$explorer_url = ( 'testnet' === $network )
				? 'https://testnet.tonviewer.com/transaction/' . rawurlencode( $tx_hash )
				: 'https://tonviewer.com/transaction/' . rawurlencode( $tx_hash );
			?>
			<div class="tonpay-box tonpay-confirmed">
				<div class="tonpay-badge">&#10004; <?php esc_html_e( 'TON Payment Confirmed', 'tonpay-for-woocommerce' ); ?></div>
				<p><?php esc_html_e( 'Thank you! Your payment has been verified on the TON blockchain.', 'tonpay-for-woocommerce' ); ?></p>
				<?php if ( ! empty( $tx_hash ) ) : ?>
					<p class="tonpay-tx-link">
						<a href="<?php echo esc_url( $explorer_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'View Transaction on Tonviewer', 'tonpay-for-woocommerce' ); ?> &rarr;
						</a>
					</p>
				<?php endif; ?>
			</div>
			<?php
			return;
		}

		$ton_amount = $order->get_meta( '_tonpay_amount' );
		$nanotons   = $order->get_meta( '_tonpay_nanotons' );
		$memo       = $order->get_meta( '_tonpay_memo' );

		if ( empty( $ton_amount ) || empty( $memo ) ) {
			return;
		}

		$ton_link = sprintf(
			'ton://transfer/%s?amount=%s&text=%s',
			rawurlencode( $this->wallet_address ),
			rawurlencode( $nanotons ),
			rawurlencode( $memo )
		);

		wp_enqueue_script( 'tonpay-checkout', TONPAY_PLUGIN_URL . 'assets/js/tonpay-checkout.js', array(), TONPAY_VERSION, true );
		wp_localize_script(
			'tonpay-checkout',
			'tonpayData',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'tonpay_verify_nonce' ),
				'orderId'  => (int) $order_id,
				'orderKey' => $order->get_order_key(),
				'tonLink'  => $ton_link,
				'i18n'     => array(
					'checking'  => __( 'Checking TON blockchain...', 'tonpay-for-woocommerce' ),
					'confirmed' => __( 'Payment confirmed! Reloading...', 'tonpay-for-woocommerce' ),
					'copied'    => __( 'Copied!', 'tonpay-for-woocommerce' ),
				),
			)
		);
		?>
		<div class="tonpay-box" id="tonpay-payment-box">
			<div class="tonpay-header">
				<h3><?php esc_html_e( 'Complete Your TON Payment', 'tonpay-for-woocommerce' ); ?></h3>
				<?php if ( 'testnet' === $this->network ) : ?>
					<span class="tonpay-testnet-tag"><?php esc_html_e( 'TESTNET', 'tonpay-for-woocommerce' ); ?></span>
				<?php endif; ?>
			</div>

			<p class="tonpay-subtitle">
				<?php esc_html_e( 'Send the exact amount below with the required Comment/Memo. Your order confirms automatically within seconds.', 'tonpay-for-woocommerce' ); ?>
			</p>

			<div class="tonpay-grid">
				<div class="tonpay-field">
					<label><?php esc_html_e( 'Amount (TON)', 'tonpay-for-woocommerce' ); ?></label>
					<div class="tonpay-copy-row">
						<code id="tonpay-amount-val"><?php echo esc_html( $ton_amount ); ?></code>
						<button type="button" class="tonpay-copy-btn" data-copy="<?php echo esc_attr( $ton_amount ); ?>"><?php esc_html_e( 'Copy', 'tonpay-for-woocommerce' ); ?></button>
					</div>
				</div>

				<div class="tonpay-field">
					<label><?php esc_html_e( 'Required Comment / Memo', 'tonpay-for-woocommerce' ); ?></label>
					<div class="tonpay-copy-row tonpay-memo-highlight">
						<code id="tonpay-memo-val"><?php echo esc_html( $memo ); ?></code>
						<button type="button" class="tonpay-copy-btn" data-copy="<?php echo esc_attr( $memo ); ?>"><?php esc_html_e( 'Copy', 'tonpay-for-woocommerce' ); ?></button>
					</div>
				</div>

				<div class="tonpay-field tonpay-full">
					<label><?php esc_html_e( 'Recipient TON Wallet', 'tonpay-for-woocommerce' ); ?></label>
					<div class="tonpay-copy-row">
						<code id="tonpay-wallet-val"><?php echo esc_html( $this->wallet_address ); ?></code>
						<button type="button" class="tonpay-copy-btn" data-copy="<?php echo esc_attr( $this->wallet_address ); ?>"><?php esc_html_e( 'Copy', 'tonpay-for-woocommerce' ); ?></button>
					</div>
				</div>
			</div>

			<div class="tonpay-actions">
				<a href="<?php echo esc_url( $ton_link ); ?>" class="tonpay-wallet-btn">
					<?php esc_html_e( 'Open in Tonkeeper / TON Wallet', 'tonpay-for-woocommerce' ); ?>
				</a>
				<button type="button" id="tonpay-verify-btn" class="tonpay-verify-btn">
					<?php esc_html_e( 'I Have Paid — Verify Now', 'tonpay-for-woocommerce' ); ?>
				</button>
			</div>

			<div id="tonpay-status-msg" class="tonpay-status" aria-live="polite">
				<?php esc_html_e( 'Auto-checking blockchain every 10 seconds...', 'tonpay-for-woocommerce' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX endpoint to verify TON payment on-chain.
	 */
	public function ajax_verify_payment() {
		check_ajax_referer( 'tonpay_verify_nonce', 'nonce' );

		$order_id  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';

		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_order_key() !== $order_key ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order.', 'tonpay-for-woocommerce' ) ) );
		}

		if ( $order->is_paid() ) {
			wp_send_json_success( array( 'paid' => true ) );
		}

		$memo       = $order->get_meta( '_tonpay_memo' );
		$nanotons   = $order->get_meta( '_tonpay_nanotons' );
		$created_at = (int) $order->get_meta( '_tonpay_created_at' );
		$network    = $order->get_meta( '_tonpay_network' );
		if ( empty( $network ) ) {
			$network = $this->network;
		}

		$result = TonPay_API::verify_ton_payment(
			$this->wallet_address,
			$memo,
			$nanotons,
			$created_at,
			$network,
			$this->api_key
		);

		if ( ! empty( $result['paid'] ) ) {
			$tx_hash = ! empty( $result['tx_hash'] ) ? $result['tx_hash'] : 'ton-verified';
			$order->update_meta_data( '_tonpay_tx_hash', $tx_hash );
			$order->payment_complete( $tx_hash );
			$order->add_order_note(
				sprintf(
					/* translators: 1: TON amount, 2: TX hash */
					__( 'TonPay verified %1$s TON on-chain. TX: %2$s', 'tonpay-for-woocommerce' ),
					esc_html( (string) $result['amount_ton'] ),
					esc_html( $tx_hash )
				)
			);
			$order->save();

			do_action( 'tonpay_payment_confirmed', $order, $result );

			wp_send_json_success(
				array(
					'paid'    => true,
					'tx_hash' => $tx_hash,
				)
			);
		}

		wp_send_json_success(
			array(
				'paid'    => false,
				'message' => isset( $result['error'] ) ? $result['error'] : __( 'Waiting for transaction...', 'tonpay-for-woocommerce' ),
			)
		);
	}
}

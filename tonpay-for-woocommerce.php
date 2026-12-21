<?php
/**
 * Plugin Name: TonPay — Direct TON & Crypto Payments for WooCommerce
 * Plugin URI: https://pulsecart-site.vercel.app/#tonpay
 * Description: Accept direct TON (The Open Network) payments in WooCommerce with 0% fees, no middleman, no KYC, and automatic on-chain verification.
 * Version: 1.0.0
 * Author: minaelham20
 * Author URI: https://pulsecart-site.vercel.app/
 * Text Domain: tonpay-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.2
 * Tested up to: 6.7
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.5
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TONPAY_VERSION', '1.0.0' );
define( 'TONPAY_PLUGIN_FILE', __FILE__ );
define( 'TONPAY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TONPAY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Initialize TonPay after plugins are loaded.
 */
add_action( 'plugins_loaded', 'tonpay_init_plugin', 11 );

function tonpay_init_plugin() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action( 'admin_notices', 'tonpay_woocommerce_missing_notice' );
		return;
	}

	require_once TONPAY_PLUGIN_DIR . 'includes/class-tonpay-api.php';
	require_once TONPAY_PLUGIN_DIR . 'includes/class-tonpay-gateway.php';

	add_filter( 'woocommerce_payment_gateways', 'tonpay_register_gateways' );
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'tonpay_plugin_action_links' );

	// Allow Pro add-on to hook in cleanly.
	do_action( 'tonpay_loaded' );
}

/**
 * Register TonPay payment gateways.
 *
 * @param array $gateways Existing gateways.
 * @return array
 */
function tonpay_register_gateways( $gateways ) {
	$gateways[] = 'TonPay_Gateway_TON';
	return apply_filters( 'tonpay_payment_gateways', $gateways );
}

/**
 * Add Settings link on Plugins page.
 *
 * @param array $links Existing links.
 * @return array
 */
function tonpay_plugin_action_links( $links ) {
	$settings_url  = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=tonpay_ton' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'tonpay-for-woocommerce' ) . '</a>';
	array_unshift( $links, $settings_link );

	if ( ! defined( 'TONPAY_PRO_VERSION' ) ) {
		$pro_link = '<a href="https://pulsecart-site.vercel.app/#tonpay" target="_blank" rel="noopener noreferrer" style="color:#0088cc;font-weight:600;">' . esc_html__( 'Get Pro (USDT + Telegram)', 'tonpay-for-woocommerce' ) . '</a>';
		$links[]  = $pro_link;
	}

	return $links;
}

/**
 * Admin notice if WooCommerce is inactive.
 */
function tonpay_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'TonPay for WooCommerce requires WooCommerce to be installed and active.', 'tonpay-for-woocommerce' );
	echo '</p></div>';
}

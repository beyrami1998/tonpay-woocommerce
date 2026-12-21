=== TonPay — Direct TON & Crypto Payments for WooCommerce ===
Contributors: minaelham20
Tags: woocommerce, ton, crypto payment, cryptocurrency, payment gateway
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept direct TON (The Open Network) payments in WooCommerce with 0% middleman fees, no KYC, and automatic on-chain verification.

== Description ==

**TonPay** lets your WooCommerce store accept **TON (The Open Network)** payments directly into your own non-custodial wallet (Tonkeeper, MyTonWallet, Telegram Wallet) with **0% platform fees** and **no KYC**.

### Free Features
* **Direct Wallet-to-Wallet Payments:** Funds go straight to your TON address (`UQ...` or `EQ...`). No third-party processor holds your money.
* **Live Exchange Rate Conversion:** Automatically converts your store currency (USD, EUR, etc.) to live TON amounts.
* **1-Click Tonkeeper / TON Wallet Deep Link:** Customers can open their wallet pre-filled with the exact amount and unique order memo.
* **Automatic On-Chain Verification:** Polls the TON blockchain and automatically marks WooCommerce orders as Paid/Processing with a Tonviewer transaction link.
* **Mainnet & Testnet Support:** Test your checkout safely on TON Testnet before going live.
* **HPOS Compatible:** Full support for WooCommerce High-Performance Order Storage.

### Pro Add-on Features (Optional)
* **USDT (TRC20) Direct Gateway:** Accept USDT on TRON directly to your wallet with automatic TronGrid verification.
* **USDT on TON (Jetton) Gateway:** Accept USDt directly on the TON network.
* **Auto Crypto Discount:** Automatically apply a configurable percentage discount when customers pay with TON or USDT.
* **Instant Telegram Payment Alerts:** Receive verified transaction hashes and order details in Telegram.

== Installation ==

1. Upload the `tonpay-for-woocommerce` folder to `/wp-content/plugins/` or install via the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **WooCommerce -> Settings -> Payments -> TonPay — Direct TON Payment**.
4. Enable the gateway, paste your TON wallet address, and save changes.

== External Services ==

This plugin connects to two public, read-only external APIs to function:

1. **CoinGecko Public API (`https://api.coingecko.com/api/v3/simple/price`)**
   * Purpose: Fetches the live TON market price in your store's currency (cached for 5 minutes via WordPress transients).
   * Data sent: Only the store currency code (no customer or order data is sent).
   * Terms: https://www.coingecko.com/en/terms

2. **TonCenter Public API (`https://toncenter.com/api/v2/getTransactions` / `https://testnet.toncenter.com/api/v2/getTransactions`)**
   * Purpose: Checks recent incoming transactions on your configured merchant TON wallet to verify that a customer's order memo and amount were received on-chain.
   * Data sent: Your configured merchant wallet address (no customer personal data is sent).
   * Terms: https://toncenter.com/

== Changelog ==

= 1.0.0 =
* Initial release with direct TON wallet payments, live exchange rates, Tonkeeper deep link, and automatic on-chain verification.

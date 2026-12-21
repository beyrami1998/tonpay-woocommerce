<?php
/**
 * TonPay Blockchain & Exchange Rate API Helper.
 *
 * @package TonPay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TonPay_API {

	/**
	 * Get live TON price in the given fiat currency (cached for 5 minutes).
	 *
	 * @param string $currency Store currency code (e.g., USD, EUR).
	 * @return float|WP_Error Price per 1 TON.
	 */
	public static function get_ton_price( $currency = 'USD' ) {
		$vs_currency   = strtolower( sanitize_text_field( $currency ) );
		$transient_key = 'tonpay_ton_rate_' . $vs_currency;
		$cached        = get_transient( $transient_key );

		if ( false !== $cached && is_numeric( $cached ) && (float) $cached > 0 ) {
			return (float) $cached;
		}

		$url = add_query_arg(
			array(
				'ids'           => 'the-open-network',
				'vs_currencies' => $vs_currency,
			),
			'https://api.coingecko.com/api/v3/simple/price'
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['the-open-network'][ $vs_currency ] ) ) {
			return new WP_Error(
				'tonpay_rate_error',
				__( 'Unable to fetch live TON exchange rate. Please try again.', 'tonpay-for-woocommerce' )
			);
		}

		$rate = (float) $body['the-open-network'][ $vs_currency ];
		if ( $rate <= 0 ) {
			return new WP_Error( 'tonpay_invalid_rate', __( 'Invalid TON rate received.', 'tonpay-for-woocommerce' ) );
		}

		set_transient( $transient_key, $rate, 5 * MINUTE_IN_SECONDS );
		return $rate;
	}

	/**
	 * Convert fiat amount to TON (rounded to 4 decimals).
	 *
	 * @param float  $fiat_amount Order total in store currency.
	 * @param string $currency    Store currency code.
	 * @return float|WP_Error
	 */
	public static function convert_to_ton( $fiat_amount, $currency = 'USD' ) {
		if ( 'TON' === strtoupper( $currency ) ) {
			return round( (float) $fiat_amount, 4 );
		}

		$rate = self::get_ton_price( $currency );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		return round( (float) $fiat_amount / $rate, 4 );
	}

	/**
	 * Convert TON float to nanotons string (1 TON = 1,000,000,000 nanotons).
	 *
	 * @param float $ton_amount Amount in TON.
	 * @return string
	 */
	public static function to_nanotons( $ton_amount ) {
		$nanotons = (int) round( (float) $ton_amount * 1000000000 );
		return (string) max( 1, $nanotons );
	}

	/**
	 * Verify incoming TON transaction on-chain via TonCenter API.
	 *
	 * @param string $wallet_address    Merchant TON address.
	 * @param string $expected_memo     Unique order memo.
	 * @param string $expected_nanotons Expected amount in nanotons.
	 * @param int    $min_timestamp     Earliest valid unix timestamp.
	 * @param string $network           'mainnet' or 'testnet'.
	 * @param string $api_key           Optional TonCenter API key.
	 * @return array Verified result ['paid' => bool, 'tx_hash' => string, 'amount_ton' => float, 'error' => string].
	 */
	public static function verify_ton_payment( $wallet_address, $expected_memo, $expected_nanotons, $min_timestamp, $network = 'mainnet', $api_key = '' ) {
		$base_url = ( 'testnet' === $network )
			? 'https://testnet.toncenter.com/api/v2/getTransactions'
			: 'https://toncenter.com/api/v2/getTransactions';

		$url = add_query_arg(
			array(
				'address' => rawurlencode( trim( $wallet_address ) ),
				'limit'   => 25,
			),
			$base_url
		);

		$headers = array( 'Accept' => 'application/json' );
		if ( ! empty( $api_key ) ) {
			$headers['X-API-Key'] = trim( $api_key );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'paid'  => false,
				'error' => $response->get_error_message(),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['ok'] ) || empty( $body['result'] ) || ! is_array( $body['result'] ) ) {
			return array(
				'paid'  => false,
				'error' => __( 'Waiting for blockchain confirmation...', 'tonpay-for-woocommerce' ),
			);
		}

		// Allow 1% tolerance for wallet rounding.
		$min_nanotons = (float) $expected_nanotons * 0.99;

		foreach ( $body['result'] as $tx ) {
			if ( empty( $tx['in_msg'] ) || empty( $tx['utime'] ) ) {
				continue;
			}

			$utime = (int) $tx['utime'];
			if ( $utime < ( (int) $min_timestamp - 120 ) ) {
				continue;
			}

			$in_msg  = $tx['in_msg'];
			$value   = isset( $in_msg['value'] ) ? (float) $in_msg['value'] : 0;
			$message = isset( $in_msg['message'] ) ? trim( (string) $in_msg['message'] ) : '';

			if ( $message === trim( $expected_memo ) && $value >= $min_nanotons ) {
				$tx_hash = isset( $tx['transaction_id']['hash'] ) ? sanitize_text_field( $tx['transaction_id']['hash'] ) : '';
				return array(
					'paid'       => true,
					'tx_hash'    => $tx_hash,
					'amount_ton' => round( $value / 1000000000, 4 ),
					'error'      => '',
				);
			}
		}

		return array(
			'paid'  => false,
			'error' => __( 'Transaction not detected yet. Please wait 10-20 seconds after sending.', 'tonpay-for-woocommerce' ),
		);
	}
}

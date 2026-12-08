<?php
/**
 * Our service: `POST /v1/search/plan` with the site key of the shared connection (the Kiss Kiss Connect module).
 * The two plugins share that one connection, because a second connect from the same address replaces the key.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Engine;

use Vscm\KissKissConnect\Client;
use Vscm\KissKissConnect\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Calls the service with the shared connection.
 */
final class Service implements Engine {

	/** The shared connection's option (the Kiss Kiss Connect module). */
	public const SITE_OPTION = 'vscm_related_service_site';

	public const DEFAULT_URL = 'https://api.vasenin.com';

	/**
	 * The service address and the site key, or null when the site is not connected (or is a copy).
	 *
	 * @return array{url: string, key: string}|null
	 */
	public static function connection(): ?array {
		if ( ! class_exists( Connection::class ) ) {
			return null;
		}
		$client     = new Client();
		$connection = new Connection();
		if ( ! $connection->connected() ) {
			return null;
		}

		return array(
			'url' => $client->url(),
			'key' => $connection->key( $client->filter_key() ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $context From Planner::context().
	 * @return array<string, mixed>
	 * @throws EngineError When no plan comes back.
	 */
	public function plan( array $context ): array {
		$connection = self::connection();
		if ( null === $connection ) {
			throw new EngineError( 'config', 'The shop is not connected to the service' );
		}
		$response = wp_remote_post(
			rtrim( $connection['url'], '/' ) . '/v1/search/plan',
			array(
				'timeout' => 60,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $connection['key'],
					'X-Aiai-Home'   => home_url(),
				),
				'body'    => (string) wp_json_encode( $context ),
			)
		);
		if ( is_wp_error( $response ) ) {
			throw new EngineError( 'transport', esc_html( $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status ) {
			$code = is_array( $data ) && isset( $data['error']['code'] ) ? (string) $data['error']['code'] : (string) $status;
			throw new EngineError( esc_html( $code ), 'HTTP ' . (int) $status );
		}
		if ( ! is_array( $data ) || ! isset( $data['plan'] ) || ! is_array( $data['plan'] ) ) {
			throw new EngineError( 'bad_response', 'The service answered no plan' );
		}

		return $data['plan'];
	}
}

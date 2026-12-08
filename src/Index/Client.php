<?php
/**
 * The service's site index over HTTP: send items, remove them, read the status, search. Every call uses the site key
 * of the shared connection; a failure is an EngineError with the service's error code.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Index;

use Vscm\KissKissSearch\Engine\EngineError;
use Vscm\KissKissSearch\Engine\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Calls `/v1/index*`.
 */
final class Client {

	/**
	 * Seconds per call: a batch is embedded on the service's CPU, a search only its query.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Make one.
	 *
	 * @param int $timeout Seconds per call.
	 */
	public function __construct( int $timeout = 30 ) {
		$this->timeout = $timeout;
	}

	/**
	 * Store items (at most 64).
	 *
	 * @param array<int, array<string, mixed>> $items From Document::item().
	 * @return array<string, mixed> indexed, unchanged, items.
	 * @throws EngineError When the service refuses or cannot be reached.
	 */
	public function items( array $items ): array {
		return $this->call( 'POST', '/v1/index/items', array( 'items' => array_values( $items ) ) );
	}

	/**
	 * Remove items by id (at most 500).
	 *
	 * @param int[] $ids The post ids.
	 * @return array<string, mixed> removed, items.
	 * @throws EngineError When the service refuses or cannot be reached.
	 */
	public function remove( array $ids ): array {
		return $this->call( 'POST', '/v1/index/remove', array( 'ids' => array_values( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Delete the whole index from the service.
	 *
	 * @return array<string, mixed>
	 * @throws EngineError When the service refuses or cannot be reached.
	 */
	public function clear(): array {
		return $this->call( 'DELETE', '/v1/index', null );
	}

	/**
	 * Items stored, stale items, the cap and the model.
	 *
	 * @return array<string, mixed>
	 * @throws EngineError When the service refuses or cannot be reached.
	 */
	public function status(): array {
		return $this->call( 'GET', '/v1/index', null );
	}

	/**
	 * The ids that answer a query, best first.
	 *
	 * @param string   $query   The visitor's words.
	 * @param int      $limit   How many.
	 * @param string   $lang    The visitor's language code, or '' for every item.
	 * @param int|null $timeout Seconds for this call, or null for the client's own.
	 * @return int[]
	 * @throws EngineError When the service refuses or cannot be reached.
	 */
	public function search( string $query, int $limit, string $lang, ?int $timeout = null ): array {
		$body = array(
			'query' => $query,
			'limit' => $limit,
		);
		if ( '' !== $lang ) {
			$body['lang'] = $lang;
		}
		$data = $this->call( 'POST', '/v1/index/search', $body, $timeout );
		if ( ! isset( $data['results'] ) || ! is_array( $data['results'] ) ) {
			throw new EngineError( 'bad_response', 'The service answered no results' );
		}

		return array_values( array_filter( array_map( static fn( $r ): int => is_array( $r ) ? (int) ( $r['id'] ?? 0 ) : 0, $data['results'] ) ) );
	}

	/**
	 * One call.
	 *
	 * @param string     $method GET, POST or DELETE.
	 * @param string     $path   The route.
	 * @param mixed|null $body    JSON body, or null.
	 * @param int|null   $timeout Seconds, or null for the client's own.
	 * @return array<string, mixed>
	 * @throws EngineError When the service refuses or cannot be reached.
	 */
	private function call( string $method, string $path, $body, ?int $timeout = null ): array {
		$connection = Service::connection();
		if ( null === $connection ) {
			throw new EngineError( 'config', 'The shop is not connected to the service' );
		}
		$args = array(
			'method'  => $method,
			'timeout' => $timeout ?? $this->timeout,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $connection['key'],
				'X-Aiai-Home'   => home_url(),
			),
		);
		if ( null !== $body ) {
			$args['body'] = (string) wp_json_encode( $body );
		}
		$response = wp_remote_request( rtrim( $connection['url'], '/' ) . $path, $args );
		if ( is_wp_error( $response ) ) {
			throw new EngineError( 'transport', esc_html( $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status ) {
			$code = is_array( $data ) && isset( $data['error']['code'] ) ? (string) $data['error']['code'] : (string) $status;
			throw new EngineError( esc_html( $code ), 'HTTP ' . (int) $status );
		}
		if ( ! is_array( $data ) ) {
			throw new EngineError( 'bad_response', 'The service answered no JSON' );
		}

		return $data;
	}
}

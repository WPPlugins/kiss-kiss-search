<?php
/**
 * The chat's endpoint: `POST /wp-json/kiss-kiss-search/v1/ask` with the message and the last turns.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

use Vscm\KissKissSearch\Engine\Engine;
use Vscm\KissKissSearch\Engine\EngineError;
use Vscm\KissKissSearch\Engine\OwnKey;
use Vscm\KissKissSearch\Engine\Service;
use Vscm\KissKissSearch\Index\Search;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Plans with the merchant's engine, runs the plan, answers the cards.
 */
final class Rest implements InitableInterface {

	public const NAMESPACE = 'kiss-kiss-search/v1';

	/** Messages per visitor address per minute: the engine costs the merchant or us per message. */
	public const PER_MINUTE = 10;

	/**
	 * The site index.
	 *
	 * @var Search
	 */
	private Search $search;

	/**
	 * Build.
	 *
	 * @param Search $search The site index.
	 */
	public function __construct( Search $search ) {
		$this->search = $search;
	}

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/ask',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'ask' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'message' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => 500,
					),
					'history' => array(
						'type'     => 'array',
						'maxItems' => 6,
						'default'  => array(),
					),
				),
			)
		);
	}

	/**
	 * Answer one message.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function ask( WP_REST_Request $request ) {
		$settings = Settings::get();
		if ( empty( $settings['chat'] ) ) {
			return new WP_Error( 'kks_off', __( 'The search chat is turned off.', 'kiss-kiss-search' ), array( 'status' => 404 ) );
		}
		if ( ! $this->allowed() ) {
			return new WP_Error( 'kks_busy', __( 'Too many messages. Please wait a minute.', 'kiss-kiss-search' ), array( 'status' => 429 ) );
		}
		$message = trim( sanitize_text_field( (string) $request->get_param( 'message' ) ) );
		if ( '' === $message ) {
			return new WP_Error( 'kks_empty', __( 'Please type what you are looking for.', 'kiss-kiss-search' ), array( 'status' => 400 ) );
		}
		$history = array_filter( (array) $request->get_param( 'history' ), 'is_array' );
		$context = Planner::context( $message, array_values( $history ), $settings );

		$engine   = $this->engine( $settings );
		$fallback = '';
		$plan     = null;
		if ( null !== $engine ) {
			try {
				$plan = Planner::sanitize( $engine->plan( $context ), $context );
			} catch ( EngineError $error ) {
				$fallback = $error->reason;
			}
		}
		if ( null === $plan || ( empty( $plan['words'] ) && empty( $plan['terms'] ) && null === $plan['price_min'] && null === $plan['price_max'] ) ) {
			$reply = null === $plan ? '' : $plan['reply'];
			$plan  = Planner::keyword_plan( $message );
			if ( '' !== $reply ) {
				$plan['reply'] = $reply;
			}
		}

		$searcher = new Searcher();
		$results  = array();
		$index    = false;
		if ( $this->search->enabled( $settings ) ) {
			$ids     = $this->search->ids( $message, 4 * Searcher::LIMIT );
			$results = null === $ids ? array() : $searcher->run_ids( $ids, $plan, (array) $settings['post_types'] );
			$index   = ! empty( $results );
		}
		if ( ! $index ) {
			$results = $searcher->run( $plan, (array) $settings['post_types'] );
		}
		$reply = (string) $plan['reply'];
		if ( empty( $results ) ) {
			$reply = __( 'Nothing found for that. Try other words, or describe it differently.', 'kiss-kiss-search' );
		} elseif ( '' === $reply ) {
			/* translators: %d: the number of results. */
			$reply = sprintf( _n( 'Found %d result.', 'Found %d results.', count( $results ), 'kiss-kiss-search' ), count( $results ) );
		}

		return new WP_REST_Response(
			array(
				'reply'    => $reply,
				'site'     => $context['site'],
				'results'  => $results,
				'plan'     => $plan,
				'engine'   => null === $engine ? 'off' : (string) $settings['engine'],
				'fallback' => $fallback,
				'index'    => $index,
			)
		);
	}

	/**
	 * The engine the merchant chose, or null for the plain keyword search.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return Engine|null
	 */
	public function engine( array $settings ): ?Engine {
		switch ( $settings['engine'] ) {
			case 'own':
				/**
				 * Seconds to wait for the merchant's own model: raise it for a slow local server.
				 *
				 * @param int $seconds The timeout.
				 */
				$timeout = (int) apply_filters( 'vscm_kks_own_key_timeout', 30 );

				return new OwnKey( (string) $settings['api_base'], (string) $settings['api_key'], (string) $settings['api_model'], max( 5, $timeout ) );
			case 'service':
				return new Service();
		}

		return null;
	}

	/**
	 * A per-address counter for the current minute; the address is hashed, never stored as is.
	 *
	 * @return bool
	 */
	private function allowed(): bool {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key     = 'vscm_kks_rate_' . substr( md5( $address . wp_salt( 'nonce' ) ), 0, 16 ) . '_' . gmdate( 'YmdHi' );
		$count   = (int) get_transient( $key );
		if ( $count >= self::PER_MINUTE ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );

		return true;
	}
}

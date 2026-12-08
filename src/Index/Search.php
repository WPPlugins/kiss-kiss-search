<?php
/**
 * Searching through the index: the site's own search results page and the chat ask the service for the ids that
 * answer the words, then WordPress loads those posts with every filter it already applies (visibility, stock, the
 * plan's prices and terms). When the service does not answer in time, the site's own search runs as before.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Index;

use Vscm\KissKissSearch\Engine\EngineError;
use Vscm\KissKissSearch\InitableInterface;
use Vscm\KissKissSearch\Settings;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * The index at search time.
 */
final class Search implements InitableInterface {

	/** Ids asked for the results page: four pages of twelve. */
	public const PAGE_IDS = 48;

	/** Seconds to wait for the service before the site's own search takes over. */
	public const TIMEOUT = 3;

	/** Seconds the same words in the same language reuse an answer. */
	public const CACHE = 600;

	/**
	 * The build, whose state says whether the index is ready.
	 *
	 * @var Sync
	 */
	private Sync $sync;

	/**
	 * The service's index.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Build.
	 *
	 * @param Sync   $sync   The build.
	 * @param Client $client The service's index.
	 */
	public function __construct( Sync $sync, Client $client ) {
		$this->sync   = $sync;
		$this->client = $client;
	}

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'pre_get_posts', array( $this, 'results_page' ) );
	}

	/**
	 * Whether searches go through the index: it is on and has been built once.
	 *
	 * @param array<string, mixed>|null $settings The settings, or null to read them.
	 * @return bool
	 */
	public function enabled( ?array $settings = null ): bool {
		$settings = $settings ?? Settings::get();
		if ( empty( $settings['index'] ) ) {
			return false;
		}
		$state = $this->sync->state();

		return $state['built_at'] > 0 || $state['items'] > 0;
	}

	/**
	 * The ids that answer these words, best first, or null when the service did not answer.
	 *
	 * @param string $words The visitor's words.
	 * @param int    $limit How many.
	 * @return int[]|null
	 */
	public function ids( string $words, int $limit ): ?array {
		$words = trim( mb_substr( $words, 0, 300 ) );
		if ( '' === $words ) {
			return null;
		}
		$lang  = Document::current_language();
		$key   = 'vscm_kks_ix_' . md5( $lang . '|' . $limit . '|' . mb_strtolower( $words ) );
		$found = get_transient( $key );
		if ( is_array( $found ) ) {
			return array_map( 'intval', $found );
		}
		/**
		 * Seconds the results page and the chat wait for the index before the site's own search runs.
		 *
		 * @param int $seconds The timeout.
		 */
		$timeout = max( 1, (int) apply_filters( 'vscm_kks_index_timeout', self::TIMEOUT ) );
		try {
			$ids = $this->client->search( $words, $limit, $lang, $timeout );
		} catch ( EngineError $error ) {
			return null;
		}
		set_transient( $key, $ids, self::CACHE );

		return $ids;
	}

	/**
	 * The site's search results page: the posts the index found, in its order, through the same query.
	 *
	 * @param WP_Query $query The query.
	 * @return void
	 */
	public function results_page( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() || $query->get( 'kks_index' ) ) {
			return;
		}
		$settings = Settings::get();
		if ( ! $this->enabled( $settings ) ) {
			return;
		}
		$ids = $this->ids( (string) $query->get( 's' ), self::PAGE_IDS );
		if ( empty( $ids ) ) {
			return;
		}
		$query->set( 'kks_index', true );
		$query->set( 'post__in', $ids );
		$query->set( 'orderby', 'post__in' );
		if ( ! $query->get( 'post_type' ) || 'any' === $query->get( 'post_type' ) ) {
			$query->set( 'post_type', (array) $settings['post_types'] );
		}
		add_filter( 'posts_search', array( $this, 'no_like' ), 10, 2 );
		add_filter( 'posts_search_orderby', array( $this, 'no_like_order' ), 10, 2 );
	}

	/**
	 * The query the index answered drops WordPress's LIKE search: the ids are the search.
	 *
	 * @param string   $search The search SQL.
	 * @param WP_Query $query  The query.
	 * @return string
	 */
	public function no_like( string $search, WP_Query $query ): string {
		return $query->get( 'kks_index' ) ? '' : $search;
	}

	/**
	 * Nor its relevance order.
	 *
	 * @param string   $orderby The order SQL.
	 * @param WP_Query $query   The query.
	 * @return string
	 */
	public function no_like_order( string $orderby, WP_Query $query ): string {
		return $query->get( 'kks_index' ) ? '' : $orderby;
	}
}

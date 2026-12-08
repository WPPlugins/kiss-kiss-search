<?php
/**
 * Runs a search plan on the site's own database: at most a few bounded queries of twelve posts each, so it fits a
 * thin host (128 MB, no object cache).
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a plan into result cards.
 */
final class Searcher {

	public const LIMIT = 12;

	/**
	 * The results for a plan: every word first, then any word, then the terms alone.
	 *
	 * @param array<string, mixed> $plan       From Planner::sanitize() or Planner::keyword_plan().
	 * @param string[]             $post_types The post types to search.
	 * @return array<int, array<string, mixed>>
	 */
	public function run( array $plan, array $post_types ): array {
		$words   = (array) $plan['words'];
		$filters = ! empty( $plan['terms'] ) || null !== $plan['price_min'] || null !== $plan['price_max'];
		if ( empty( $words ) && ! $filters ) {
			return array();
		}

		$ids = $this->ids( $plan, $post_types, implode( ' ', $words ) );
		if ( empty( $ids ) && count( $words ) > 1 ) {
			foreach ( $words as $word ) {
				$ids = array_values( array_unique( array_merge( $ids, $this->ids( $plan, $post_types, (string) $word ) ) ) );
				if ( count( $ids ) >= self::LIMIT ) {
					break;
				}
			}
		}
		if ( empty( $ids ) && $filters && ! empty( $words ) ) {
			$ids = $this->ids( $plan, $post_types, '' );
		}

		return array_map( array( $this, 'card' ), array_slice( $ids, 0, self::LIMIT ) );
	}

	/**
	 * The results among ids the index found, in its order: with the plan's terms, prices and sort, and without them
	 * when they leave nothing.
	 *
	 * @param int[]                $ids        The index's ids, best first.
	 * @param array<string, mixed> $plan       The plan; its words are not used, the index read the message.
	 * @param string[]             $post_types The post types to search.
	 * @return array<int, array<string, mixed>>
	 */
	public function run_ids( array $ids, array $plan, array $post_types ): array {
		if ( empty( $ids ) ) {
			return array();
		}
		$found = $this->ids( $plan, $post_types, '', $ids );
		if ( empty( $found ) && ( ! empty( $plan['terms'] ) || null !== $plan['price_min'] || null !== $plan['price_max'] ) ) {
			$found = $this->ids( Planner::keyword_plan( '' ), $post_types, '', $ids );
		}

		return array_map( array( $this, 'card' ), array_slice( $found, 0, self::LIMIT ) );
	}

	/**
	 * One query's post ids.
	 *
	 * @param array<string, mixed> $plan       The plan.
	 * @param string[]             $post_types The post types.
	 * @param string               $search     The search words, or '' for the filters alone.
	 * @param int[]                $only       Ids to choose from, in this order, or none.
	 * @return int[]
	 */
	private function ids( array $plan, array $post_types, string $search, array $only = array() ): array {
		$args = array(
			'post_type'           => $post_types,
			'post_status'         => 'publish',
			'posts_per_page'      => self::LIMIT,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( ! empty( $only ) ) {
			$args['post__in']       = array_map( 'intval', $only );
			$args['orderby']        = 'post__in';
			$args['posts_per_page'] = self::LIMIT;
		}

		$tax_query = array( 'relation' => 'AND' );
		foreach ( (array) $plan['terms'] as $taxonomy => $terms ) {
			$tax_query[] = array(
				'taxonomy' => (string) $taxonomy,
				'field'    => 'name',
				'terms'    => (array) $terms,
			);
		}
		$shop = Settings::is_shop() && in_array( 'product', $post_types, true );
		if ( $shop ) {
			$hidden = array( 'exclude-from-search' );
			if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
				$hidden[] = 'outofstock';
			}
			$tax_query[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => $hidden,
				'operator' => 'NOT IN',
			);
		}
		if ( count( $tax_query ) > 1 ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded to twelve posts.
		}

		if ( $shop && ( null !== $plan['price_min'] || null !== $plan['price_max'] ) ) {
			$range = array(
				'key'  => '_price',
				'type' => 'DECIMAL(10,2)',
			);
			if ( null !== $plan['price_min'] && null !== $plan['price_max'] ) {
				$range['value']   = array( $plan['price_min'], $plan['price_max'] );
				$range['compare'] = 'BETWEEN';
			} elseif ( null !== $plan['price_min'] ) {
				$range['value']   = $plan['price_min'];
				$range['compare'] = '>=';
			} else {
				$range['value']   = $plan['price_max'];
				$range['compare'] = '<=';
			}
			$args['meta_query'] = array( $range ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded to twelve posts.
		}

		switch ( $plan['sort'] ) {
			case 'price_asc':
			case 'price_desc':
				if ( $shop ) {
					$args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded to twelve posts.
					$args['orderby']  = 'meta_value_num';
					$args['order']    = 'price_asc' === $plan['sort'] ? 'ASC' : 'DESC';
				}
				break;
			case 'newest':
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
		}

		return array_map( 'intval', ( new WP_Query( $args ) )->posts );
	}

	/**
	 * A result card: a product with its image and price, or an article with its excerpt.
	 *
	 * @param int $id The post id.
	 * @return array<string, mixed>
	 */
	private function card( int $id ): array {
		$card = array(
			'id'    => $id,
			'type'  => (string) get_post_type( $id ),
			'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES ),
			'url'   => (string) get_permalink( $id ),
			'image' => (string) get_the_post_thumbnail_url( $id, 'woocommerce_thumbnail' ),
		);
		if ( 'product' === $card['type'] && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$card = array_merge( $card, self::prices( $product ) );
				if ( '' === $card['image'] ) {
					$card['image'] = function_exists( 'wc_placeholder_img_src' ) ? (string) wc_placeholder_img_src() : '';
				}
			}
		} else {
			$card['excerpt'] = wp_trim_words( wp_strip_all_tags( (string) get_the_excerpt( $id ) ), 24 );
			$card['date']    = (string) get_the_date( '', $id );
		}

		return $card;
	}

	/**
	 * The price as plain text: a range for a variable product, and the regular price beside a sale price.
	 *
	 * @param \WC_Product $product The product.
	 * @return array<string, string>
	 */
	private static function prices( $product ): array {
		$text = static fn( $amount ): string => html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES );
		if ( $product instanceof \WC_Product_Variable ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( '' === (string) $min ) {
				return array();
			}

			return array( 'price' => $min === $max ? $text( $min ) : $text( $min ) . ' – ' . $text( $max ) );
		}
		if ( '' === (string) $product->get_price() ) {
			return array();
		}
		$out = array( 'price' => $text( wc_get_price_to_display( $product ) ) );
		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
			$out['regular_price'] = $text( wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ) );
		}

		return $out;
	}
}

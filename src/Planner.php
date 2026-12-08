<?php
/**
 * The search plan: what the chat sends to an engine, and the cleaning of what comes back. It mirrors the service's
 * own (service/src/search.ts) so the visitor sees the same thing whichever engine the merchant picked.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the context, the prompt and the plan.
 */
final class Planner {

	public const SORTS = array( 'relevance', 'price_asc', 'price_desc', 'newest' );

	public const MAX_WORDS = 8;

	public const MAX_TERMS = 200;

	public const SYSTEM_PROMPT = "You turn a visitor's message to a website's search chat into a search plan. You never answer from your own "
		. 'knowledge and never invent content: the website runs your plan on its own database. Choose terms only from the'
		. ' lists given, by their exact spelling. Words are short search keywords (the product or topic, synonyms the '
		. 'site is likely to use), not sentences. Use prices only for a shop and only when the visitor names a budget. '
		. 'The reply is one short, friendly, plain-text line shown above the results (no HTML, no markdown, at most 200 '
		. "characters), in the visitor's language.";

	/**
	 * What an engine needs: the message, the last turns, the site type and the ticked taxonomies' most used terms.
	 *
	 * @param string                           $message  The visitor's message.
	 * @param array<int, array<string, mixed>> $history  Earlier turns, as the visitor's browser sent them.
	 * @param array<string, mixed>             $settings The settings.
	 * @return array<string, mixed>
	 */
	public static function context( string $message, array $history, array $settings ): array {
		$taxonomies = array();
		foreach ( (array) $settings['taxonomies'] as $name ) {
			$taxonomy = get_taxonomy( (string) $name );
			if ( ! $taxonomy ) {
				continue;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy->name,
					'hide_empty' => true,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => self::MAX_TERMS,
					'fields'     => 'names',
				)
			);
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}
			$taxonomies[] = array(
				'name'  => $taxonomy->name,
				'label' => substr( (string) $taxonomy->labels->name, 0, 100 ),
				'terms' => array_values( array_map( static fn( $t ) => substr( html_entity_decode( (string) $t, ENT_QUOTES ), 0, 100 ), $terms ) ),
			);
		}
		$turns = array();
		foreach ( array_slice( $history, -6 ) as $turn ) {
			$role = ( $turn['role'] ?? '' ) === 'assistant' ? 'assistant' : 'user';
			$text = substr( sanitize_text_field( (string) ( $turn['text'] ?? '' ) ), 0, 500 );
			if ( '' !== $text ) {
				$turns[] = array(
					'role' => $role,
					'text' => $text,
				);
			}
		}
		$context = array(
			'message'    => $message,
			'history'    => $turns,
			'site'       => Settings::is_shop() && in_array( 'product', (array) $settings['post_types'], true ) ? 'shop' : 'blog',
			'post_types' => array_values( (array) $settings['post_types'] ),
			'taxonomies' => $taxonomies,
		);
		if ( 'shop' === $context['site'] && function_exists( 'get_woocommerce_currency' ) ) {
			$context['currency'] = (string) get_woocommerce_currency();
		}

		return $context;
	}

	/**
	 * The user prompt for an engine that takes a prompt (the merchant's own key); the service builds its own.
	 *
	 * @param array<string, mixed> $context From context().
	 * @return string
	 */
	public static function prompt( array $context ): string {
		$parts   = array();
		$parts[] = 'shop' === $context['site']
			? 'The website is an online shop' . ( empty( $context['currency'] ) ? '' : ' (prices in ' . $context['currency'] . ')' ) . '.'
			: 'The website publishes articles.';
		if ( ! empty( $context['post_types'] ) ) {
			$parts[] = 'Content types searched: ' . implode( ', ', $context['post_types'] ) . '.';
		}
		foreach ( $context['taxonomies'] as $taxonomy ) {
			$parts[] = sprintf( 'Taxonomy "%s" (%s) terms: %s', $taxonomy['name'], $taxonomy['label'], implode( ' | ', $taxonomy['terms'] ) );
		}
		if ( ! empty( $context['history'] ) ) {
			$parts[] = "Conversation so far:\n" . implode( "\n", array_map( static fn( $t ) => $t['role'] . ': ' . $t['text'], $context['history'] ) );
		}
		$parts[] = "Visitor's message: " . $context['message'];
		$parts[] = 'Answer as {"words": [<keyword>], "terms": [{"taxonomy": <name>, "terms": [<term>]}], "price_min": <number or null>, "price_max": <number or null>, "sort": "relevance" | "price_asc" | "price_desc" | "newest", "reply": "<one line>"}.';

		return implode( "\n\n", $parts );
	}

	/**
	 * Keep only what the site can run: known terms in the site's spelling, eight short words, a shop's prices, a known
	 * sort and a plain-text reply.
	 *
	 * @param mixed                $raw     What the engine answered.
	 * @param array<string, mixed> $context From context().
	 * @return array{words: string[], terms: array<string, string[]>, price_min: ?float, price_max: ?float, sort: string, reply: string}
	 */
	public static function sanitize( $raw, array $context ): array {
		$data  = is_array( $raw ) ? $raw : array();
		$words = array();
		foreach ( (array) ( $data['words'] ?? array() ) as $word ) {
			$word = substr( trim( wp_strip_all_tags( is_scalar( $word ) ? (string) $word : '' ) ), 0, 40 );
			if ( '' === $word || in_array( strtolower( $word ), array_map( 'strtolower', $words ), true ) || count( $words ) >= self::MAX_WORDS ) {
				continue;
			}
			$words[] = $word;
		}

		$known = array();
		foreach ( $context['taxonomies'] as $taxonomy ) {
			foreach ( $taxonomy['terms'] as $term ) {
				$known[ $taxonomy['name'] ][ strtolower( $term ) ] = $term;
			}
		}
		$terms    = array();
		$terms_in = $data['terms'] ?? array();
		// The service answers a map, a model the list form the prompt asks for.
		if ( is_array( $terms_in ) && ! array_is_list( $terms_in ) ) {
			$terms_in = array_map(
				static fn( $name, $names ) => array(
					'taxonomy' => $name,
					'terms'    => $names,
				),
				array_keys( $terms_in ),
				$terms_in
			);
		}
		foreach ( (array) $terms_in as $entry ) {
			$name = is_array( $entry ) ? (string) ( $entry['taxonomy'] ?? '' ) : '';
			if ( ! isset( $known[ $name ] ) ) {
				continue;
			}
			foreach ( (array) ( $entry['terms'] ?? array() ) as $term ) {
				$spelled = is_string( $term ) ? ( $known[ $name ][ strtolower( trim( $term ) ) ] ?? null ) : null;
				if ( null !== $spelled && ! in_array( $spelled, $terms[ $name ] ?? array(), true ) ) {
					$terms[ $name ][] = $spelled;
				}
			}
		}

		$shop = 'shop' === $context['site'];
		$min  = $shop ? self::price( $data['price_min'] ?? null ) : null;
		$max  = $shop ? self::price( $data['price_max'] ?? null ) : null;
		if ( null !== $min && null !== $max && $min > $max ) {
			list( $min, $max ) = array( $max, $min );
		}
		$sort = in_array( $data['sort'] ?? '', self::SORTS, true ) ? (string) $data['sort'] : 'relevance';
		if ( ! $shop && 0 === strpos( $sort, 'price' ) ) {
			$sort = 'relevance';
		}
		$reply = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( is_string( $data['reply'] ?? null ) ? $data['reply'] : '' ) ) ?? '' );

		return array(
			'words'     => $words,
			'terms'     => $terms,
			'price_min' => $min,
			'price_max' => $max,
			'sort'      => $sort,
			'reply'     => function_exists( 'mb_substr' ) ? mb_substr( $reply, 0, 200 ) : substr( $reply, 0, 200 ),
		);
	}

	/**
	 * The plan with no engine, or when the engine fails: the message's own words.
	 *
	 * @param string $message The visitor's message.
	 * @return array{words: string[], terms: array<string, string[]>, price_min: ?float, price_max: ?float, sort: string, reply: string}
	 */
	public static function keyword_plan( string $message ): array {
		$stop  = array_flip( explode( ' ', 'a an and any are as at be for from i in is it me my of on or the to with want need looking show find some please under over below above than less more cheap cheapest new newest' ) );
		$words = array();
		foreach ( preg_split( '/[^\p{L}\p{N}-]+/u', strtolower( $message ) ) as $word ) {
			if ( strlen( $word ) > 1 && ! isset( $stop[ $word ] ) && ! is_numeric( $word ) && ! in_array( $word, $words, true ) ) {
				$words[] = $word;
			}
		}

		return array(
			'words'     => array_slice( $words, 0, self::MAX_WORDS ),
			'terms'     => array(),
			'price_min' => null,
			'price_max' => null,
			'sort'      => 'relevance',
			'reply'     => '',
		);
	}

	/**
	 * A price, or null when it is not a non-negative number.
	 *
	 * @param mixed $raw The value.
	 * @return float|null
	 */
	private static function price( $raw ): ?float {
		if ( is_numeric( $raw ) && (float) $raw >= 0 ) {
			return (float) $raw;
		}

		return null;
	}
}

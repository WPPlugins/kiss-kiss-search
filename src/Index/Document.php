<?php
/**
 * What the index gets for one post: its title, the names of its terms (and a product's attributes), the start of its
 * text without the sentences many posts share, and its language. Only public content, and only what a visitor of the
 * site could read.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Index;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds index items.
 */
final class Document {

	/** The sentences shared by many posts (safety warnings, delivery notes), as hashes. */
	public const BOILERPLATE_OPTION = 'vscm_kks_index_boilerplate';

	/** Characters of text per item: the prototype measured names and terms first, then a short start of the text. */
	public const TEXT_LENGTH = 600;

	/** Posts read to learn the shared sentences, at the start of each full build. */
	public const SAMPLE = 300;

	/**
	 * Whether a visitor could find this post: published, not password-protected, of a searched type, and for a
	 * product, not hidden from search.
	 *
	 * @param WP_Post              $post     The post.
	 * @param array<string, mixed> $settings The settings.
	 * @return bool
	 */
	public static function indexable( WP_Post $post, array $settings ): bool {
		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		if ( ! in_array( $post->post_type, (array) $settings['post_types'], true ) ) {
			return false;
		}
		if ( 'product' === $post->post_type && taxonomy_exists( 'product_visibility' ) ) {
			$hidden = wp_get_object_terms( $post->ID, 'product_visibility', array( 'fields' => 'slugs' ) );
			if ( is_array( $hidden ) && in_array( 'exclude-from-search', $hidden, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The item for a post.
	 *
	 * @param WP_Post              $post     The post.
	 * @param array<string, mixed> $settings The settings.
	 * @return array<string, mixed>
	 */
	public static function item( WP_Post $post, array $settings ): array {
		$title = self::plain( get_the_title( $post ) );
		$item  = array(
			'id'    => (int) $post->ID,
			'title' => '' === $title ? '#' . $post->ID : mb_substr( $title, 0, 300 ),
		);
		$terms = self::terms( $post, $settings );
		if ( '' !== $terms ) {
			$item['terms'] = mb_substr( $terms, 0, 600 );
		}
		$text = self::text( $post );
		if ( '' !== $text ) {
			$item['text'] = $text;
		}
		$lang = self::language( $post );
		if ( '' !== $lang ) {
			$item['lang'] = $lang;
		}

		return $item;
	}

	/**
	 * Learn the shared sentences from a sample of the searched posts: a sentence in at least five of them and in one
	 * of every twenty is boilerplate. Bounded to SAMPLE posts, so it fits one cron run on a thin host.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return int How many sentences were found.
	 */
	public static function learn_boilerplate( array $settings ): int {
		$ids   = get_posts(
			array(
				'post_type'      => (array) $settings['post_types'],
				'post_status'    => 'publish',
				'posts_per_page' => self::SAMPLE,
				'orderby'        => 'rand',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$count = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			foreach ( array_unique( self::sentences( self::plain( $post->post_excerpt . ' ' . $post->post_content ), 21 ) ) as $sentence ) {
				$hash           = md5( $sentence );
				$count[ $hash ] = ( $count[ $hash ] ?? 0 ) + 1;
			}
		}
		$floor  = max( 5, (int) ceil( count( $ids ) / 20 ) );
		$shared = array_keys( array_filter( $count, static fn( int $n ): bool => $n >= $floor ) );
		update_option( self::BOILERPLATE_OPTION, $shared, false );

		return count( $shared );
	}

	/**
	 * The names of the post's terms in the ticked taxonomies, and a product's attribute values.
	 *
	 * @param WP_Post              $post     The post.
	 * @param array<string, mixed> $settings The settings.
	 * @return string
	 */
	private static function terms( WP_Post $post, array $settings ): string {
		$names      = array();
		$taxonomies = array_unique( array_merge( (array) $settings['taxonomies'], 'product' === $post->post_type ? array( 'product_brand' ) : array() ) );
		foreach ( $taxonomies as $taxonomy ) {
			if ( ! taxonomy_exists( (string) $taxonomy ) || ! is_object_in_taxonomy( $post->post_type, (string) $taxonomy ) ) {
				continue;
			}
			$terms = wp_get_object_terms( $post->ID, (string) $taxonomy, array( 'fields' => 'names' ) );
			if ( is_array( $terms ) ) {
				$names = array_merge( $names, $terms );
			}
		}
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				foreach ( $product->get_attributes() as $attribute ) {
					if ( ! $attribute->get_visible() ) {
						continue;
					}
					$names = array_merge( $names, $attribute->is_taxonomy() ? (array) wc_get_product_terms( $post->ID, $attribute->get_name(), array( 'fields' => 'names' ) ) : $attribute->get_options() );
				}
			}
		}

		return implode( ', ', array_unique( array_filter( array_map( array( self::class, 'plain' ), $names ) ) ) );
	}

	/**
	 * The start of the excerpt and text, without the shared sentences.
	 *
	 * @param WP_Post $post The post.
	 * @return string
	 */
	private static function text( WP_Post $post ): string {
		$shared = get_option( self::BOILERPLATE_OPTION, array() );
		$shared = is_array( $shared ) ? array_flip( $shared ) : array();
		$kept   = array();
		$length = 0;
		foreach ( self::sentences( self::plain( $post->post_excerpt . ' ' . strip_shortcodes( $post->post_content ) ) ) as $sentence ) {
			if ( isset( $shared[ md5( $sentence ) ] ) ) {
				continue;
			}
			$kept[]  = $sentence;
			$length += mb_strlen( $sentence ) + 1;
			if ( $length >= self::TEXT_LENGTH ) {
				break;
			}
		}

		return mb_substr( implode( ' ', $kept ), 0, self::TEXT_LENGTH );
	}

	/**
	 * The post's language with WPML or Polylang, or ''.
	 *
	 * @param WP_Post $post The post.
	 * @return string
	 */
	public static function language( WP_Post $post ): string {
		$details = apply_filters( 'wpml_post_language_details', null, $post->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API: the filter WPML documents for a post's language.
		if ( is_array( $details ) && ! empty( $details['language_code'] ) ) {
			return self::code( (string) $details['language_code'] );
		}
		if ( function_exists( 'pll_get_post_language' ) ) {
			return self::code( (string) pll_get_post_language( $post->ID ) );
		}

		return '';
	}

	/**
	 * The visitor's language with WPML or Polylang, or ''.
	 *
	 * @return string
	 */
	public static function current_language(): string {
		$wpml = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API: the filter WPML documents for the visitor's language.
		if ( is_string( $wpml ) && '' !== $wpml && 'all' !== $wpml ) {
			return self::code( $wpml );
		}
		if ( function_exists( 'pll_current_language' ) ) {
			return self::code( (string) pll_current_language() );
		}

		return '';
	}

	/**
	 * A language code the service accepts.
	 *
	 * @param string $code The code.
	 * @return string
	 */
	private static function code( string $code ): string {
		$code = strtolower( preg_replace( '/[^a-zA-Z_-]/', '', $code ) ?? '' );

		return substr( $code, 0, 10 );
	}

	/**
	 * Text with no tags, entities or runs of spaces.
	 *
	 * @param mixed $text The text.
	 * @return string
	 */
	public static function plain( $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The sentences of a text, of at least `$min` characters.
	 *
	 * @param string $text Plain text.
	 * @param int    $min  The shortest sentence kept.
	 * @return string[]
	 */
	private static function sentences( string $text, int $min = 1 ): array {
		$parts = preg_split( '/(?<=[.!?])\s+/u', $text );

		return array_values( array_filter( is_array( $parts ) ? $parts : array(), static fn( string $s ): bool => mb_strlen( $s ) >= $min ) );
	}
}

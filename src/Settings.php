<?php
/**
 * The plugin's settings: one option, never autoloaded into every page beyond what WordPress does for small options.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and cleans the settings.
 */
final class Settings {

	public const OPTION = 'vscm_kks_settings';

	public const ENGINES = array( 'off', 'own', 'service' );

	/** The bar's and the chat's colour scheme: light, dark, or the visitor's device's. */
	public const SCHEMES = array( 'light', 'dark', 'auto' );

	/**
	 * The accent the Look field shows until the merchant picks the site's own: the Kiss Kiss tokens' light kiss
	 * (dev/design/tokens.json). While it is the accent, the bar and the chat take the palette's own kiss, so the dark
	 * palette keeps its own pink (C-ae19ec8).
	 */
	public const ACCENT = '#d6245c';

	/** The default before C-ae19ec8, which every save stored without the merchant choosing it: it reads as ACCENT. */
	public const EARLIER_ACCENT = '#6b4eff';

	/** The tokens' on-kiss of the light and the dark palette: a picked accent's text takes the one of higher contrast. */
	public const ON_ACCENT = array( '#ffffff', '#1a1220' );

	/**
	 * The defaults: chat on, no engine yet (the chat then runs a plain keyword search), the site's main content.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$shop = self::is_shop();

		return array(
			'chat'           => true,
			'replace_search' => true,
			'engine'         => 'off',
			'index'          => false,
			'scheme'         => 'light',
			'accent'         => self::ACCENT,
			'api_base'       => '',
			'api_key'        => '',
			'api_model'      => '',
			'post_types'     => $shop ? array( 'product' ) : array( 'post', 'page' ),
			'taxonomies'     => $shop ? array( 'product_cat', 'product_tag' ) : array( 'category', 'post_tag' ),
		);
	}

	/**
	 * Whether WooCommerce is active, so results are product cards.
	 *
	 * @return bool
	 */
	public static function is_shop(): bool {
		return class_exists( 'WooCommerce' ) && post_type_exists( 'product' );
	}

	/**
	 * The stored settings over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Clean what the settings form sent. An empty key field keeps the stored key, so the key is never printed back.
	 *
	 * @param mixed $input The raw form values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get();
		$engine  = isset( $input['engine'] ) ? sanitize_key( (string) $input['engine'] ) : 'off';
		$scheme  = isset( $input['scheme'] ) ? sanitize_key( (string) $input['scheme'] ) : 'light';
		$accent  = sanitize_hex_color( (string) ( $input['accent'] ?? '' ) );
		$key     = isset( $input['api_key'] ) ? trim( sanitize_text_field( (string) $input['api_key'] ) ) : '';

		$post_types = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ), array_keys( self::searchable_post_types() ) ) );
		$taxonomies = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['taxonomies'] ?? array() ) ), array_keys( self::searchable_taxonomies() ) ) );

		return array(
			'chat'           => ! empty( $input['chat'] ),
			'replace_search' => ! empty( $input['replace_search'] ),
			'engine'         => in_array( $engine, self::ENGINES, true ) ? $engine : 'off',
			'index'          => ! empty( $input['index'] ),
			'scheme'         => in_array( $scheme, self::SCHEMES, true ) ? $scheme : 'light',
			'accent'         => is_string( $accent ) && '' !== $accent ? $accent : self::ACCENT,
			'api_base'       => esc_url_raw( trim( (string) ( $input['api_base'] ?? '' ) ), array( 'https', 'http' ) ),
			'api_key'        => '' === $key ? (string) $current['api_key'] : $key,
			'api_model'      => substr( sanitize_text_field( (string) ( $input['api_model'] ?? '' ) ), 0, 100 ),
			'post_types'     => $post_types ? $post_types : self::defaults()['post_types'],
			'taxonomies'     => $taxonomies,
		);
	}

	/**
	 * The stored colour scheme, one of SCHEMES.
	 *
	 * @param array<string, mixed>|null $settings The settings, or null to read them.
	 * @return string
	 */
	public static function scheme( ?array $settings = null ): string {
		$scheme = (string) ( $settings ?? self::get() )['scheme'];

		return in_array( $scheme, self::SCHEMES, true ) ? $scheme : 'light';
	}

	/**
	 * The stored accent as a #rrggbb colour, or the default one.
	 *
	 * @param array<string, mixed>|null $settings The settings, or null to read them.
	 * @return string
	 */
	public static function accent( ?array $settings = null ): string {
		$accent = sanitize_hex_color( (string) ( $settings ?? self::get() )['accent'] );
		if ( ! is_string( $accent ) || '' === $accent || self::EARLIER_ACCENT === strtolower( $accent ) ) {
			return self::ACCENT;
		}

		return $accent;
	}

	/**
	 * The accent the merchant picked, or null while it is the default: the bar and the chat then take the palette's
	 * own kiss.
	 *
	 * @param array<string, mixed>|null $settings The settings, or null to read them.
	 * @return string|null
	 */
	public static function custom_accent( ?array $settings = null ): ?string {
		$accent = self::accent( $settings );

		return self::ACCENT === strtolower( $accent ) ? null : $accent;
	}

	/**
	 * The text colour on an accent: of ON_ACCENT, the one with the higher WCAG contrast against it.
	 *
	 * @param string $accent A #rgb or #rrggbb colour.
	 * @return string
	 */
	public static function on_accent( string $accent ): string {
		$on = self::ON_ACCENT;
		$l  = self::luminance( $accent );

		return ( max( $l, self::luminance( $on[0] ) ) + 0.05 ) / ( min( $l, self::luminance( $on[0] ) ) + 0.05 )
			>= ( max( $l, self::luminance( $on[1] ) ) + 0.05 ) / ( min( $l, self::luminance( $on[1] ) ) + 0.05 ) ? $on[0] : $on[1];
	}

	/**
	 * A colour's WCAG relative luminance.
	 *
	 * @param string $hex A #rgb or #rrggbb colour.
	 * @return float
	 */
	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$l = array();
		foreach ( str_split( str_pad( substr( $hex, 0, 6 ), 6, '0' ), 2 ) as $i => $pair ) {
			$c       = hexdec( $pair ) / 255;
			$l[ $i ] = $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		}

		return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
	}

	/**
	 * Public post types a visitor can see, by name.
	 *
	 * @return array<string, string>
	 */
	public static function searchable_post_types(): array {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$out[ $type->name ] = (string) $type->labels->name;
		}

		return $out;
	}

	/**
	 * Public taxonomies with a visible archive, by name: categories, tags, product attributes, custom ones.
	 *
	 * @return array<string, string>
	 */
	public static function searchable_taxonomies(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( in_array( $taxonomy->name, array( 'post_format', 'product_type', 'product_visibility', 'product_shipping_class' ), true ) ) {
				continue;
			}
			$out[ $taxonomy->name ] = (string) $taxonomy->labels->name;
		}

		return $out;
	}
}

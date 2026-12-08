<?php
/**
 * The search bar: a shortcode, and in place of the theme's search forms. Its sparkle button opens the chat.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the bar and loads the chat.
 */
final class Frontend implements InitableInterface {

	/** The bar's own style: inline in <head>, so the bar is styled at the first paint. */
	public const BAR_HANDLE = 'vscm-kks-search-bar';

	/**
	 * The class each scheme adds to `kk` on the bar and the chat: tokens.css gives `.kk` the light palette, `kk-dark`
	 * the dark one and `kk-auto` the visitor's device's (C-ae19ec8).
	 */
	private const PALETTES = array(
		'light' => '',
		'dark'  => 'kk-dark',
		'auto'  => 'kk-auto',
	);

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function init(): void {
		add_shortcode( 'kiss_kiss_search', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		$settings = Settings::get();
		if ( ! empty( $settings['replace_search'] ) ) {
			add_filter( 'get_search_form', array( $this, 'render' ), 20 );
			add_filter( 'get_product_search_form', array( $this, 'render' ), 20 );
		}
	}

	/**
	 * Register the Kiss Kiss tokens and the chat's script and style, which depends on them (render() enqueues them in the
	 * footer where a bar is shown: the chat opens only after a click), and add the bar's own style inline to <head>,
	 * with the tokens it reads, so a visitor never sees a bar unstyled while the page loads and a page loads no file of
	 * the plugin until a bar is drawn (C-ae19ec8; wordpress.org's Plugin Check refuses a stylesheet on every page).
	 *
	 * @return void
	 */
	public function assets(): void {
		$base = plugin_dir_url( VSCM_KKS_FILE ) . 'assets/';
		if ( ! wp_style_is( Admin::TOKENS, 'registered' ) ) {
			wp_register_style( Admin::TOKENS, $base . 'design/tokens.css', array(), self::version( 'design/tokens.css' ) );
		}
		if ( $this->bar_expected() ) {
			$this->enqueue_bar_style();
		}
		wp_register_style( 'vscm-kks-search', $base . 'search.css', array( Admin::TOKENS ), self::version( 'search.css' ) );
		wp_register_script( 'vscm-kks-search', $base . 'search.js', array(), self::version( 'search.js' ), array( 'in_footer' => true ) );
		wp_localize_script(
			'vscm-kks-search',
			'kissKissSearch',
			array(
				'endpoint' => esc_url_raw( rest_url( Rest::NAMESPACE . '/ask' ) ),
				'scheme'   => Settings::scheme(),
				'palette'  => self::palette( Settings::scheme() ),
				'notice'   => 'off' === Settings::get()['engine'] ? '' : __( 'Your messages are read by a language model to search this site. Do not type personal details.', 'kiss-kiss-search' ),
				'i18n'     => array(
					'title'       => __( 'Ask in your own words', 'kiss-kiss-search' ),
					'placeholder' => Settings::is_shop() ? __( 'What are you looking for?', 'kiss-kiss-search' ) : __( 'What do you want to read about?', 'kiss-kiss-search' ),
					'send'        => __( 'Send', 'kiss-kiss-search' ),
					'close'       => __( 'Close', 'kiss-kiss-search' ),
					'thinking'    => __( 'Searching…', 'kiss-kiss-search' ),
					'error'       => __( 'Something went wrong. Please try again.', 'kiss-kiss-search' ),
					'hello'       => Settings::is_shop() ? __( 'Tell me what you need, and I will find it in this shop.', 'kiss-kiss-search' ) : __( 'Tell me what you are looking for, and I will find it on this site.', 'kiss-kiss-search' ),
				),
			)
		);
	}

	/**
	 * An asset's version: the plugin's, and the file's own time. A file that changes gets a new address, so a browser
	 * or a page cache never keeps the old one within the same plugin version (as happened on 2026-12-01: the chat kept
	 * the cached 0.2.0 stylesheet after its colours changed).
	 *
	 * @param string $asset The file, relative to assets/.
	 * @return string
	 */
	public static function version( string $asset ): string {
		$file = dirname( VSCM_KKS_FILE ) . '/assets/' . $asset;
		$time = is_file( $file ) ? filemtime( $file ) : false;

		return VSCM_KKS_VERSION . ( false === $time ? '' : '.' . $time );
	}

	/**
	 * Whether the bar's style goes in <head>: on every front-end page by default, since a bar can come from places the
	 * plugin cannot see before the page is drawn (a widget, a page builder's own field), and the style is small.
	 *
	 * @return bool
	 */
	public function bar_expected(): bool {
		/**
		 * Whether the bar's style goes inline in <head>. A site that never shows the bar on some pages can return false
		 * there; a bar on such a page still enqueues its style, which WordPress then prints late, once.
		 *
		 * @param bool $expected True by default.
		 */
		return (bool) apply_filters( 'vscm_kks_bar_in_head', true );
	}

	/**
	 * Enqueue the bar's style once, as an inline style on a handle of its own (no file to wait for).
	 *
	 * @return void
	 */
	private function enqueue_bar_style(): void {
		if ( wp_style_is( self::BAR_HANDLE, 'enqueued' ) || wp_style_is( self::BAR_HANDLE, 'done' ) ) {
			return;
		}
		wp_register_style( self::BAR_HANDLE, false, array(), VSCM_KKS_VERSION );
		wp_enqueue_style( self::BAR_HANDLE );
		wp_add_inline_style( self::BAR_HANDLE, self::bar_css() );
	}

	/**
	 * The bar's style, printed on every page: the tokens it reads (bar_tokens()), then assets/bar.css, both without
	 * comments or spare spaces. When the merchant picked an accent on the Search screen, it starts with it, its text
	 * colour and its hover, which the bar and the chat read from --kks-brand, --kks-on-brand and --kks-brand-hover;
	 * otherwise they take the palette's own kiss.
	 *
	 * @return string
	 */
	public static function bar_css(): string {
		$css    = self::bar_tokens() . self::minify( self::asset( 'bar.css' ) );
		$accent = Settings::custom_accent();
		if ( null === $accent ) {
			return $css;
		}

		return ':root{--kks-brand:' . $accent . ';--kks-on-brand:' . Settings::on_accent( $accent ) . ';--kks-brand-hover:color-mix(in srgb,' . $accent . ' 82%,black)}' . $css;
	}

	/**
	 * The tokens the bar's style reads, from assets/design/tokens.css: its three palettes (light, dark, the visitor's
	 * device's dark) with only the --kk-* properties bar.css names, and the @font-face of Onest 400, the one font the
	 * bar draws with, at its address. tokens.css itself comes with the chat's style, where a bar is drawn.
	 *
	 * @return string
	 */
	public static function bar_tokens(): string {
		preg_match_all( '/var\((--kk-[\w-]+)/', self::asset( 'bar.css' ), $read );
		$read  = array_flip( $read[1] );
		$fonts = plugins_url( 'assets/fonts/', VSCM_KKS_FILE );
		$css   = (string) preg_replace_callback(
			'/@font-face\s*\{[^}]*\}/',
			static function ( array $face ) use ( $fonts ): string {
				if ( false === strpos( $face[0], "'Onest'" ) || 1 !== preg_match( '/font-weight:\s*400;/', $face[0] ) ) {
					return '';
				}

				return str_replace( "url('../fonts/", "url('" . $fonts, $face[0] );
			},
			self::asset( 'design/tokens.css' )
		);
		$css   = self::minify(
			(string) preg_replace_callback(
				'/(--kk-[\w-]+)\s*:[^;{}]*;/',
				static function ( array $property ) use ( $read ): string {
					return isset( $read[ $property[1] ] ) ? $property[0] : '';
				},
				$css
			)
		);
		// The blocks left empty, the innermost first.
		do {
			$css = (string) preg_replace( '/[^{};]+\{\}/', '', $css, -1, $emptied );
		} while ( $emptied > 0 );

		return $css;
	}

	/**
	 * One of the plugin's own assets, without its comments.
	 *
	 * @param string $asset The file, relative to assets/.
	 * @return string
	 */
	private static function asset( string $asset ): string {
		$css = file_get_contents( dirname( VSCM_KKS_FILE ) . '/assets/' . $asset ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own file, not a URL.

		return is_string( $css ) ? (string) preg_replace( '#/\*.*?\*/#s', '', $css ) : '';
	}

	/**
	 * A stylesheet without spare spaces: none around braces, semicolons and commas, or after a colon.
	 *
	 * @param string $css The stylesheet.
	 * @return string
	 */
	private static function minify( string $css ): string {
		$css = (string) preg_replace( '/\s+/', ' ', $css );
		$css = (string) preg_replace( '/\s*([{};,])\s*/', '$1', $css );

		return trim( (string) preg_replace( '/:\s+/', ':', $css ) );
	}

	/**
	 * The palette classes of a scheme: `kk`, and `kk-dark` or `kk-auto`.
	 *
	 * @param string $scheme One of Settings::SCHEMES.
	 * @return string
	 */
	public static function palette( string $scheme ): string {
		return trim( 'kk ' . ( self::PALETTES[ $scheme ] ?? '' ) );
	}

	/**
	 * The bar's markup. A plain submit is the site's normal search, so it works without JavaScript. When <head> did not
	 * carry the bar's style, the first bar enqueues it.
	 *
	 * @return string
	 */
	public function render(): string {
		$settings = Settings::get();
		if ( ! wp_style_is( 'vscm-kks-search', 'registered' ) ) {
			$this->assets();
		}
		wp_enqueue_style( 'vscm-kks-search' );
		if ( ! empty( $settings['chat'] ) ) {
			wp_enqueue_script( 'vscm-kks-search' );
		}
		$this->enqueue_bar_style();
		$id     = wp_unique_id( 'kks-' );
		$scheme = Settings::scheme( $settings );
		$html   = '<form role="search" method="get" class="' . esc_attr( trim( 'kk kks-bar kks-scheme-' . $scheme . ' ' . self::PALETTES[ $scheme ] ) ) . '" action="' . esc_url( home_url( '/' ) ) . '">'
			. '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html__( 'Search for:', 'kiss-kiss-search' ) . '</label>'
			. '<input type="search" id="' . esc_attr( $id ) . '" class="kks-input" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="' . esc_attr__( 'Search…', 'kiss-kiss-search' ) . '" />';
		if ( Settings::is_shop() && array( 'product' ) === array_values( (array) $settings['post_types'] ) ) {
			$html .= '<input type="hidden" name="post_type" value="product" />';
		}
		$html .= '<button type="submit" class="kks-submit">' . esc_html__( 'Search', 'kiss-kiss-search' ) . '</button>';
		if ( ! empty( $settings['chat'] ) ) {
			$html .= '<button type="button" class="kks-spark" aria-haspopup="dialog" title="' . esc_attr__( 'Ask in your own words', 'kiss-kiss-search' ) . '">'
				. '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M12 2l2.2 6.6L21 11l-6.8 2.4L12 20l-2.2-6.6L3 11l6.8-2.4z" fill="currentColor"/></svg>'
				. '<span class="screen-reader-text">' . esc_html__( 'Ask in your own words', 'kiss-kiss-search' ) . '</span></button>';
		}

		return $html . '</form>';
	}
}

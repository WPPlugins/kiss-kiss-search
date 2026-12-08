<?php
/**
 * The Search menu item (beside Related Products): the chat, the engine and what is searched, in the Kiss Kiss design
 * system's look, as the Related Products screen.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

use Vscm\KissKissSearch\Engine\EngineError;
use Vscm\KissKissConnect\Card;
use Vscm\KissKissConnect\Client;
use Vscm\KissKissConnect\Screens;
use Vscm\KissKissConnect\Status;
use Vscm\KissKissSearch\Engine\Service;
use Vscm\KissKissSearch\Index\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * The settings page.
 */
final class Admin implements InitableInterface {

	public const PAGE = 'kiss-kiss-search';

	/** The design tokens and the fonts' @font-face: the free plugin's tokens.css, copied unchanged. */
	public const TOKENS = 'vscm-kks-tokens';

	/** The design system's components: the free plugin's admin.css, copied unchanged. */
	public const STYLE = 'vscm-kks-admin';

	/** What the components lack here: the choice lists, the status line, the own key's fields. */
	public const SCREEN_STYLE = 'vscm-kks-search-admin';

	/**
	 * The menu icon: the bar's sparkle in one path, filled black so WordPress's svg-painter tints it with the admin
	 * colour scheme, as it does the dashicons and Related Products' mark.
	 */
	private const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="black" d="M12 2l2.2 6.6L21 11l-6.8 2.4L12 20l-2.2-6.6L3 11l6.8-2.4z"/></svg>';

	/**
	 * The page's address.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * The icon as add_menu_page() takes it.
	 *
	 * @return string
	 */
	public static function icon(): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the data URI WordPress asks for.
		return 'data:image/svg+xml;base64,' . base64_encode( self::ICON );
	}

	/**
	 * The site index's build.
	 *
	 * @var Sync
	 */
	private Sync $sync;

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string
	 */
	private string $screen = '';

	/**
	 * Ends the request after a redirect: exit, or a test's stand-in.
	 *
	 * @var callable|null
	 */
	private $stop;

	/**
	 * Build.
	 *
	 * @param Sync          $sync The site index's build.
	 * @param callable|null $stop Ends the request after a redirect; null exits.
	 */
	public function __construct( Sync $sync, ?callable $stop = null ) {
		$this->sync = $sync;
		$this->stop = $stop;
	}

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VSCM_KKS_FILE ), array( $this, 'links' ) );
		add_action( 'admin_post_vscm_kks_index', array( $this, 'index_action' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'init', array( $this, 'connect_screen' ) );
	}

	/** The consent version this screen shows. */
	public const CONSENT_VERSION = 'search-1';

	/**
	 * Register this screen with the shared connection module: the consent, the words and Search's rows.
	 *
	 * @return void
	 */
	public function connect_screen(): void {
		if ( ! class_exists( Screens::class ) ) {
			return;
		}
		Screens::register(
			'kiss-kiss-search',
			array(
				'version'         => VSCM_KKS_VERSION,
				'consent_version' => self::CONSENT_VERSION,
				'consent'         => $this->consent(),
				'url'             => self::url(),
				'capability'      => 'search',
				'texts'           => array(
					'title'                      => __( 'Site connection', 'kiss-kiss-search' ),
					'badge_none'                 => __( 'Not connected', 'kiss-kiss-search' ),
					'badge_copy'                 => __( 'A copy', 'kiss-kiss-search' ),
					'badge_refused'              => __( 'Refused', 'kiss-kiss-search' ),
					'badge_connected'            => __( 'Connected', 'kiss-kiss-search' ),
					'connect'                    => __( 'Connect', 'kiss-kiss-search' ),
					'connect_copy'               => __( 'Connect this copy as a site of its own', 'kiss-kiss-search' ),
					'disconnect'                 => __( 'Disconnect site', 'kiss-kiss-search' ),
					'refresh'                    => __( 'Refresh', 'kiss-kiss-search' ),
					/* translators: %s: the site's address. */
					'connected_home'             => __( '%s is connected to the Kiss Kiss service, for every Kiss Kiss plugin on this site.', 'kiss-kiss-search' ),
					'connected_code'             => __( 'This site is connected to the Kiss Kiss service with a key set in its code (the vscm_related_service filter), for every Kiss Kiss plugin on this site. Nothing here changes it.', 'kiss-kiss-search' ),
					'copy'                       => __( 'This is a copy of a connected site (its address or environment changed), so it calls nothing. Connect it to give it a connection of its own.', 'kiss-kiss-search' ),
					'refused'                    => __( 'The Kiss Kiss service refuses this site\'s key. Disconnect, then connect again.', 'kiss-kiss-search' ),
					'not_configured'             => __( 'The Kiss Kiss service is not available yet.', 'kiss-kiss-search' ),
					'notice_connected'           => __( 'This site is connected to the Kiss Kiss service.', 'kiss-kiss-search' ),
					'notice_disconnected'        => __( 'This site is disconnected: nothing is sent to the Kiss Kiss service.', 'kiss-kiss-search' ),
					'notice_refreshed'           => __( 'The status is up to date.', 'kiss-kiss-search' ),
					'notice_unreachable'         => __( 'The Kiss Kiss service did not answer. Try again later.', 'kiss-kiss-search' ),
					'notice_already_connected'   => __( 'This site is already connected.', 'kiss-kiss-search' ),
					'notice_transport'           => __( 'The Kiss Kiss service could not be reached. Try again later.', 'kiss-kiss-search' ),
					'notice_config'              => __( 'The Kiss Kiss service is not available yet.', 'kiss-kiss-search' ),
					'notice_site_revoked'        => __( 'This site has been suspended by the Kiss Kiss service.', 'kiss-kiss-search' ),
					/* translators: %s: the reason the service gave. */
					'notice_verification_failed' => __( 'The Kiss Kiss service could not confirm this site at its address (%s). Check that the site is public, then try again.', 'kiss-kiss-search' ),
					/* translators: %d: seconds. */
					'notice_rate_limited'        => __( 'Too many attempts. Try again in %d seconds.', 'kiss-kiss-search' ),
					/* translators: %s: the service's error. */
					'notice_error'               => __( 'The Kiss Kiss service refused to connect: %s', 'kiss-kiss-search' ),
					'plan'                       => __( 'Plan', 'kiss-kiss-search' ),
					'plan_free'                  => __( 'Free plan', 'kiss-kiss-search' ),
					'plan_expired'               => __( 'Free plan: the licence ended', 'kiss-kiss-search' ),
					'plan_revoked'               => __( 'Free plan: the licence was refunded', 'kiss-kiss-search' ),
					/* translators: %s: the date the licence ends. */
					'plan_licence'               => __( 'Licence, until %s', 'kiss-kiss-search' ),
					'buy'                        => __( 'Get a licence', 'kiss-kiss-search' ),
					'extend'                     => __( 'Extend the licence', 'kiss-kiss-search' ),
					'cabinet'                    => __( 'Your licence', 'kiss-kiss-search' ),
				),
				'rows'            => array( $this, 'connect_rows' ),
			)
		);
	}

	/**
	 * Search's rows on the card: the chat's allowance this month and the site index.
	 *
	 * @param Status $status The site's status.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public function connect_rows( Status $status ): array {
		$search = $status->part( 'search' );
		$rows   = array(
			array(
				__( 'Chat messages this month', 'kiss-kiss-search' ),
				null === $search
					? __( 'Unknown: the service did not answer', 'kiss-kiss-search' )
					/* translators: 1: messages used, 2: the monthly allowance. */
					: sprintf( __( '%1$s of %2$s', 'kiss-kiss-search' ), number_format_i18n( $search['used'] ), number_format_i18n( $search['limit'] ) ),
			),
		);
		$state  = $this->sync->state();
		$rows[] = array(
			__( 'Site index', 'kiss-kiss-search' ),
			empty( Settings::get()['index'] )
				? __( 'Off', 'kiss-kiss-search' )
				/* translators: %s: items in the index. */
				: sprintf( __( '%s items', 'kiss-kiss-search' ), number_format_i18n( $state['items'] ) ),
		);

		return $rows;
	}

	/**
	 * What this plugin sends once connected, and the terms, as the card shows them before Connect.
	 *
	 * @return string HTML.
	 */
	private function consent(): string {
		return '<p class="kk-text-strong">' . esc_html(
			sprintf(
				/* translators: %s: version of the consent text. */
				__( 'What Kiss Kiss Search sends (version %s)', 'kiss-kiss-search' ),
				self::CONSENT_VERSION
			)
		) . '</p><p class="kk-muted">'
			. esc_html__( 'With the Kiss Kiss service as the chat\'s model: each message, the last six turns and the names of the categories and tags you tick.', 'kiss-kiss-search' ) . ' '
			. esc_html__( 'With the site index on: the title, categories, tags, visible attributes, the start of the text and the language of every published item you search, in the background, and each search\'s words.', 'kiss-kiss-search' ) . ' '
			. esc_html__( 'Nothing about your customers or orders. The service runs in the EU.', 'kiss-kiss-search' )
			. '</p><p class="kk-muted">' . sprintf(
			/* translators: 1: Terms of Use link, 2: Privacy Policy link. */
				esc_html__( 'By connecting you agree to the %1$s and the %2$s.', 'kiss-kiss-search' ),
				'<a href="' . esc_url( Client::sales_url( 'shop/terms/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms of Use', 'kiss-kiss-search' ) . '</a>',
				'<a href="' . esc_url( Client::sales_url( 'shop/privacy/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy Policy', 'kiss-kiss-search' ) . '</a>'
			) . '</p>';
	}

	/**
	 * The design system's styles, on this screen only. Handles of its own, so the free plugin's (the same files) never
	 * collide with them when both plugins are active.
	 *
	 * @param string $hook_suffix The current admin screen's hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->screen || $hook_suffix !== $this->screen ) {
			return;
		}
		$base = plugin_dir_url( VSCM_KKS_FILE ) . 'assets/design/';
		wp_enqueue_style( self::TOKENS, $base . 'tokens.css', array(), Frontend::version( 'design/tokens.css' ) );
		wp_enqueue_style( self::STYLE, $base . 'admin.css', array( self::TOKENS ), Frontend::version( 'design/admin.css' ) );
		wp_enqueue_style( self::SCREEN_STYLE, $base . 'search-admin.css', array( self::STYLE ), Frontend::version( 'design/search-admin.css' ) );
	}

	/**
	 * The index buttons: rebuild it, or delete it from the service.
	 *
	 * @return void
	 */
	public function index_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You may not change these settings.', 'kiss-kiss-search' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'vscm_kks_index' );
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$done = 'none';
		if ( 'rebuild' === $do && ! empty( Settings::get()['index'] ) ) {
			$this->sync->rebuild();
			$done = 'rebuild';
		} elseif ( 'delete' === $do ) {
			$done = $this->sync->forget() ? 'deleted' : 'delete_failed';
		}
		wp_safe_redirect( add_query_arg( 'kks_index', $done, self::url() ) );
		$this->stop();
	}

	/**
	 * Exit, or the test's stand-in.
	 *
	 * @return void
	 */
	private function stop(): void {
		if ( null !== $this->stop ) {
			( $this->stop )();

			return;
		}
		exit;
	}

	/**
	 * The index line under the toggle: items on the service, the build, the last error.
	 *
	 * @return string Plain text.
	 */
	public function index_status(): string {
		$state = $this->sync->state();
		$parts = array();
		try {
			$status  = $this->sync->client()->status();
			$parts[] = sprintf(
				/* translators: 1: items in the index, 2: the most it holds. */
				__( '%1$s of at most %2$s items are in the index.', 'kiss-kiss-search' ),
				number_format_i18n( (int) ( $status['items'] ?? 0 ) ),
				number_format_i18n( (int) ( $status['max_items'] ?? 0 ) )
			);
		} catch ( EngineError $error ) {
			/* translators: %s: the service's error code. */
			$parts[] = sprintf( __( 'The service did not answer (%s).', 'kiss-kiss-search' ), $error->reason );
		}
		if ( 'building' === $state['phase'] ) {
			/* translators: %s: posts sent so far. */
			$parts[] = sprintf( __( 'Building: %s posts sent so far.', 'kiss-kiss-search' ), number_format_i18n( $state['sent'] ) );
		} elseif ( $state['built_at'] > 0 ) {
			/* translators: %s: how long ago. */
			$parts[] = sprintf( __( 'Last built %s ago.', 'kiss-kiss-search' ), human_time_diff( $state['built_at'] ) );
		}
		if ( '' !== $state['error'] ) {
			/* translators: %s: the error code. */
			$parts[] = sprintf( __( 'The last batch failed (%s) and will be tried again.', 'kiss-kiss-search' ), $state['error'] );
		}

		return implode( ' ', $parts );
	}

	/**
	 * The menu entry.
	 *
	 * @return void
	 */
	public function menu(): void {
		$this->screen = (string) add_menu_page( __( 'Search', 'kiss-kiss-search' ), __( 'Search', 'kiss-kiss-search' ), 'manage_options', self::PAGE, array( $this, 'page' ), self::icon() );
	}

	/**
	 * The option.
	 *
	 * @return void
	 */
	public function settings(): void {
		register_setting(
			self::PAGE,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * A Settings link on the plugins screen.
	 *
	 * @param string[] $links The links.
	 * @return string[]
	 */
	public function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'kiss-kiss-search' ) . '</a>' );

		return $links;
	}

	/**
	 * The page, in the Kiss Kiss design system's components, as the Related Products screen: one card of settings saved
	 * through options.php, and the site index's own card with its two buttons.
	 *
	 * @return void
	 */
	public function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Settings::get();
		$name  = Settings::OPTION;
		$field = static fn( string $key ): string => esc_attr( $name . '[' . $key . ']' );
		?>
		<div class="wrap">
			<hr class="wp-header-end" />
			<div class="kk">
				<div class="kk-page">
					<div class="kk-heading">
						<h1 class="kk-title"><?php esc_html_e( 'Search', 'kiss-kiss-search' ); ?></h1>
						<span class="kk-badge kk-badge--kiss"><?php esc_html_e( 'FREE', 'kiss-kiss-search' ); ?></span>
					</div>
					<p class="kk-intro"><?php esc_html_e( 'A search box with a chat: visitors describe what they want in their own words and get your own content back. Put it anywhere with the [kiss_kiss_search] shortcode.', 'kiss-kiss-search' ); ?></p>
					<?php $this->outcome_notice(); ?>
					<?php
					if ( class_exists( Card::class ) ) {
						Card::render( 'kiss-kiss-search' );
					}
					?>
					<form method="post" action="options.php" class="kk-card" novalidate>
						<?php settings_fields( self::PAGE ); ?>
						<?php
						$this->switch_row( 'chat', $field( 'chat' ), __( 'Chat button', 'kiss-kiss-search' ), __( 'Show the sparkle button that opens the chat in the search box.', 'kiss-kiss-search' ), ! empty( $s['chat'] ) );
						$this->switch_row( 'replace_search', $field( 'replace_search' ), __( "Replace the theme's search", 'kiss-kiss-search' ), __( "Use this search box in place of the theme's search forms. Otherwise, place it with the shortcode.", 'kiss-kiss-search' ), ! empty( $s['replace_search'] ) );
						?>
						<div class="kk-row">
							<div>
								<h3 class="kk-row__title" id="kks-look-title"><?php esc_html_e( 'Look', 'kiss-kiss-search' ); ?></h3>
								<p class="kk-row__help"><?php esc_html_e( 'The colours of the search box and the chat. Pick your site\'s own accent, so they fit your theme.', 'kiss-kiss-search' ); ?></p>
							</div>
							<div class="kks-fields">
								<fieldset class="kks-choices" aria-labelledby="kks-look-title">
									<?php
									$schemes = array(
										'light' => __( 'Light', 'kiss-kiss-search' ),
										'dark'  => __( 'Dark', 'kiss-kiss-search' ),
										'auto'  => __( 'Follow the visitor\'s device (light or dark)', 'kiss-kiss-search' ),
									);
									foreach ( $schemes as $scheme => $label ) :
										?>
										<label class="kks-choice"><input type="radio" name="<?php echo $field( 'scheme' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $field. ?>" value="<?php echo esc_attr( $scheme ); ?>" <?php checked( $scheme, Settings::scheme( $s ) ); ?> /> <span><?php echo esc_html( $label ); ?></span></label>
									<?php endforeach; ?>
								</fieldset>
								<div class="kk-field">
									<label class="kk-field__label" for="kks-accent"><?php esc_html_e( 'Accent colour', 'kiss-kiss-search' ); ?></label>
									<input class="kk-input kks-color" type="color" id="kks-accent" name="<?php echo $field( 'accent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $field. ?>" value="<?php echo esc_attr( Settings::accent( $s ) ); ?>" aria-describedby="kks-accent-hint" />
									<p class="kk-field__hint" id="kks-accent-hint"><?php esc_html_e( 'The chat button, the focus ring and the visitor\'s messages in the chat.', 'kiss-kiss-search' ); ?></p>
								</div>
							</div>
						</div>
						<div class="kk-row">
							<div>
								<h3 class="kk-row__title" id="kks-engine-title"><?php esc_html_e( 'Who reads the messages', 'kiss-kiss-search' ); ?></h3>
								<p class="kk-row__help"><?php esc_html_e( 'With a model, the visitor\'s message and the names of the categories and tags you tick below are sent to it. Nothing else leaves the site, and the results always come from this site.', 'kiss-kiss-search' ); ?></p>
							</div>
							<div class="kks-fields">
								<fieldset class="kks-choices" aria-labelledby="kks-engine-title">
									<?php
									$engines = array(
										'off'     => __( 'Nobody: a plain keyword search on this site', 'kiss-kiss-search' ),
										'own'     => __( 'A language model with your own API key (any OpenAI-compatible API)', 'kiss-kiss-search' ),
										'service' => __( 'The Kiss Kiss service, through the Site connection above', 'kiss-kiss-search' ),
									);
									foreach ( $engines as $engine => $label ) :
										?>
										<label class="kks-choice"><input type="radio" name="<?php echo $field( 'engine' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $field. ?>" value="<?php echo esc_attr( $engine ); ?>" <?php checked( $engine, $s['engine'] ); ?> /> <span><?php echo esc_html( $label ); ?></span></label>
									<?php endforeach; ?>
								</fieldset>
								<p class="kks-status">
									<?php
									if ( null !== Service::connection() ) {
										esc_html_e( 'This site is connected to the Kiss Kiss service (Site connection, above).', 'kiss-kiss-search' );
									} else {
										esc_html_e( 'This site is not connected to the Kiss Kiss service yet: connect it under Site connection, above.', 'kiss-kiss-search' );
									}
									?>
								</p>
								<div class="kks-fields kks-own">
									<div class="kk-field">
										<label class="kk-field__label" for="kks-api-base"><?php esc_html_e( 'API address', 'kiss-kiss-search' ); ?></label>
										<input class="kk-input" type="url" id="kks-api-base" name="<?php echo $field( 'api_base' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $field. ?>" value="<?php echo esc_attr( (string) $s['api_base'] ); ?>" aria-describedby="kks-api-base-hint" />
										<p class="kk-field__hint" id="kks-api-base-hint"><?php esc_html_e( 'Your provider\'s OpenAI-compatible address, ending in /v1, as its documentation gives it.', 'kiss-kiss-search' ); ?></p>
									</div>
									<div class="kk-field">
										<label class="kk-field__label" for="kks-api-key"><?php esc_html_e( 'API key', 'kiss-kiss-search' ); ?></label>
										<input class="kk-input" type="password" id="kks-api-key" autocomplete="off" name="<?php echo $field( 'api_key' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $field. ?>" value="" placeholder="<?php echo esc_attr( '' === $s['api_key'] ? '' : '••••' . substr( (string) $s['api_key'], -4 ) ); ?>" aria-describedby="kks-api-key-hint" />
										<p class="kk-field__hint" id="kks-api-key-hint"><?php esc_html_e( 'Leave it empty to keep the saved key.', 'kiss-kiss-search' ); ?></p>
									</div>
									<div class="kk-field">
										<label class="kk-field__label" for="kks-api-model"><?php esc_html_e( 'Model', 'kiss-kiss-search' ); ?></label>
										<input class="kk-input" type="text" id="kks-api-model" name="<?php echo $field( 'api_model' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $field. ?>" value="<?php echo esc_attr( (string) $s['api_model'] ); ?>" />
									</div>
								</div>
							</div>
						</div>
						<?php
						$this->switch_row(
							'index',
							$field( 'index' ),
							__( 'Search by meaning', 'kiss-kiss-search' ),
							__( 'The title, categories, tags, attributes and the start of the text of every published item you search are sent to the Kiss Kiss service in the background and kept there as search vectors while this is on. Visitors then find items in their own words and in other languages, on the search results page and in the chat. Turning it off deletes the index from the service.', 'kiss-kiss-search' ),
							! empty( $s['index'] )
						);
						$this->choices_row( __( 'Content searched', 'kiss-kiss-search' ), __( 'What the search box and the chat look through.', 'kiss-kiss-search' ), $field( 'post_types' ), Settings::searchable_post_types(), (array) $s['post_types'], false );
						$this->choices_row( __( 'Categories and tags the chat may use', 'kiss-kiss-search' ), __( 'The model may narrow a search to these. Their names are sent with each message.', 'kiss-kiss-search' ), $field( 'taxonomies' ), Settings::searchable_taxonomies(), (array) $s['taxonomies'], true );
						?>
						<div class="kk-actions">
							<button type="submit" class="kk-button"><?php esc_html_e( 'Save changes', 'kiss-kiss-search' ); ?></button>
						</div>
					</form>
					<?php if ( ! empty( $s['index'] ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kk-card">
							<input type="hidden" name="action" value="vscm_kks_index" />
							<?php wp_nonce_field( 'vscm_kks_index' ); ?>
							<div class="kk-row">
								<div>
									<h3 class="kk-row__title"><?php esc_html_e( 'Site index', 'kiss-kiss-search' ); ?></h3>
									<p class="kk-row__help"><?php echo esc_html( $this->index_status() ); ?></p>
								</div>
								<div class="kks-index-actions">
									<button type="submit" class="kk-button kk-button--secondary" name="do" value="rebuild"><?php esc_html_e( 'Rebuild the index', 'kiss-kiss-search' ); ?></button>
									<button type="submit" class="kk-button kk-button--secondary" name="do" value="delete"><?php esc_html_e( 'Delete the index from the service', 'kiss-kiss-search' ); ?></button>
								</div>
							</div>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * One setting with a switch: the title and help on the left, the switch with its label on the right.
	 *
	 * @param string $key     The field's key, for the ids.
	 * @param string $name    Its escaped input name.
	 * @param string $title   Its title, also the switch's label.
	 * @param string $help    The help under the title.
	 * @param bool   $checked Whether it is on.
	 * @return void
	 */
	private function switch_row( string $key, string $name, string $title, string $help, bool $checked ): void {
		$id = 'kks-' . str_replace( '_', '-', $key );
		?>
		<div class="kk-row">
			<div>
				<h3 class="kk-row__title"><?php echo esc_html( $title ); ?></h3>
				<p class="kk-row__help" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
			</div>
			<label class="kk-switch" for="<?php echo esc_attr( $id ); ?>">
				<input class="kk-switch__input" type="checkbox" role="switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller's $field. ?>" value="1" aria-describedby="<?php echo esc_attr( $id ); ?>-help" <?php checked( $checked ); ?> />
				<span class="kk-switch__label"><?php echo esc_html( $title ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * A list of checkboxes: the content types or the taxonomies.
	 *
	 * @param string                $title    The row's title.
	 * @param string                $help     Its help.
	 * @param string                $name     The escaped input name, without the [].
	 * @param array<string, string> $options  Value => label.
	 * @param string[]              $selected The ticked values.
	 * @param bool                  $codes    Whether to show each value beside its label.
	 * @return void
	 */
	private function choices_row( string $title, string $help, string $name, array $options, array $selected, bool $codes ): void {
		$id = 'kks-' . md5( $name );
		?>
		<div class="kk-row">
			<div>
				<h3 class="kk-row__title" id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></h3>
				<p class="kk-row__help"><?php echo esc_html( $help ); ?></p>
			</div>
			<fieldset class="kks-choices" aria-labelledby="<?php echo esc_attr( $id ); ?>">
				<?php foreach ( $options as $value => $label ) : ?>
					<label class="kks-choice"><input type="checkbox" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller's $field. ?>[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $selected, true ) ); ?> /> <span><?php echo esc_html( $label ); ?>
					<?php
					if ( $codes ) :
						?>
						<code><?php echo esc_html( $value ); ?></code><?php endif; ?></span></label>
				<?php endforeach; ?>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * The notice that names what the last action did: a save, or an index button.
	 *
	 * @return void
	 */
	private function outcome_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only flags of the redirects.
		$saved = isset( $_GET['settings-updated'] ) && 'true' === sanitize_key( wp_unslash( $_GET['settings-updated'] ) );
		$index = isset( $_GET['kks_index'] ) ? sanitize_key( wp_unslash( $_GET['kks_index'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $saved ) {
			$this->notice( 'success', __( 'Settings saved.', 'kiss-kiss-search' ) );
		}
		if ( 'rebuild' === $index ) {
			$this->notice( 'success', __( 'The index is being rebuilt in the background.', 'kiss-kiss-search' ) );
		} elseif ( 'deleted' === $index ) {
			$this->notice( 'success', __( 'The index was deleted from the service.', 'kiss-kiss-search' ) );
		} elseif ( 'delete_failed' === $index ) {
			$this->notice( 'danger', __( 'The service did not confirm the deletion. Try again.', 'kiss-kiss-search' ) );
		}
	}

	/**
	 * A Notice: a status for success, an alert for a failure.
	 *
	 * @param string $tone  success or danger.
	 * @param string $title The notice's title.
	 * @return void
	 */
	private function notice( string $tone, string $title ): void {
		?>
		<div class="kk-notice kk-notice--<?php echo esc_attr( $tone ); ?>" role="<?php echo 'danger' === $tone ? 'alert' : 'status'; ?>">
			<div class="kk-notice__body">
				<p class="kk-notice__title"><?php echo esc_html( $title ); ?></p>
			</div>
		</div>
		<?php
	}
}

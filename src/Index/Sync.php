<?php
/**
 * Keeps the service's index in step with the site, in the background: a full build in batches of 32 posts from a
 * stored cursor, then the posts that change, from a queue that save, trash and delete fill. One batch per cron run,
 * so no request walks the catalogue (rule 24) and a thin host is never held up.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Index;

use Vscm\KissKissSearch\Engine\EngineError;
use Vscm\KissKissSearch\InitableInterface;
use Vscm\KissKissSearch\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The build and the queue.
 */
final class Sync implements InitableInterface {

	public const HOOK = 'vscm_kks_index_run';

	public const STATE_OPTION = 'vscm_kks_index_state';

	public const QUEUE_OPTION = 'vscm_kks_index_queue';

	/** Posts per batch: one embedding call on the service. */
	public const BATCH = 32;

	/** Ids the queue holds before it gives up and asks for a full build. */
	public const QUEUE_MAX = 2000;

	/** Seconds before a failed batch is tried again. */
	public const RETRY = 300;

	/**
	 * The service's index.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Build.
	 *
	 * @param Client $client The service's index.
	 */
	public function __construct( Client $client ) {
		$this->client = $client;
	}

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'save_post', array( $this, 'saved' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'deleted' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'settings_changed' ), 10, 2 );
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'settings_added' ), 10, 2 );
	}

	/**
	 * The settings were saved for the first time.
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The value.
	 * @return void
	 */
	public function settings_added( string $option, $value ): void {
		unset( $option );
		$this->settings_changed( array(), $value );
	}

	/**
	 * The stored state over its defaults.
	 *
	 * @return array{phase: string, cursor: int, built_at: int, sent: int, items: int, error: string, error_at: int}
	 */
	public function state(): array {
		$stored = get_option( self::STATE_OPTION, array() );
		$state  = array_merge(
			array(
				'phase'    => 'idle',
				'cursor'   => 0,
				'built_at' => 0,
				'sent'     => 0,
				'items'    => 0,
				'error'    => '',
				'error_at' => 0,
			),
			is_array( $stored ) ? $stored : array()
		);

		return array(
			'phase'    => 'building' === $state['phase'] ? 'building' : 'idle',
			'cursor'   => (int) $state['cursor'],
			'built_at' => (int) $state['built_at'],
			'sent'     => (int) $state['sent'],
			'items'    => (int) $state['items'],
			'error'    => (string) $state['error'],
			'error_at' => (int) $state['error_at'],
		);
	}

	/**
	 * Start a full build from the first post. Items whose text did not change cost the service nothing.
	 *
	 * @return void
	 */
	public function rebuild(): void {
		$state = $this->state();
		$this->save(
			array_merge(
				$state,
				array(
					'phase'  => 'building',
					'cursor' => 0,
					'sent'   => 0,
					'error'  => '',
				)
			)
		);
		$this->schedule( 0 );
	}

	/**
	 * Delete the index from the service and forget the build; the queue goes too.
	 *
	 * @return bool Whether the service confirmed it.
	 */
	public function forget(): bool {
		delete_option( self::STATE_OPTION );
		delete_option( self::QUEUE_OPTION );
		wp_clear_scheduled_hook( self::HOOK );
		try {
			$this->client()->clear();

			return true;
		} catch ( EngineError $error ) {
			return false;
		}
	}

	/**
	 * A searched post was saved: queue it (run() sends it, or removes it when a visitor can no longer find it).
	 *
	 * @param int      $post_id The post id.
	 * @param \WP_Post $post    The post.
	 * @return void
	 */
	public function saved( int $post_id, $post ): void {
		$settings = Settings::get();
		if ( empty( $settings['index'] ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, (array) $settings['post_types'], true ) ) {
			return;
		}
		$this->enqueue( 'upsert', $post_id );
	}

	/**
	 * A post was deleted: queue its removal.
	 *
	 * @param int $post_id The post id.
	 * @return void
	 */
	public function deleted( int $post_id ): void {
		if ( empty( Settings::get()['index'] ) ) {
			return;
		}
		$this->enqueue( 'remove', $post_id );
	}

	/**
	 * The settings were saved: turning the index on builds it, off deletes it, and other content rebuilds it.
	 *
	 * @param mixed $before The old value.
	 * @param mixed $after  The new value.
	 * @return void
	 */
	public function settings_changed( $before, $after ): void {
		$before = is_array( $before ) ? $before : array();
		$after  = is_array( $after ) ? $after : array();
		$was    = ! empty( $before['index'] );
		$now    = ! empty( $after['index'] );
		$same   = ( $before['post_types'] ?? null ) === ( $after['post_types'] ?? null ) && ( $before['taxonomies'] ?? null ) === ( $after['taxonomies'] ?? null );
		if ( $now && ( ! $was || ! $same ) ) {
			$this->rebuild();
		} elseif ( $was && ! $now ) {
			$this->forget();
		}
	}

	/**
	 * One cron run: a batch of the build, then a batch of the queue. Schedules the next run while work is left.
	 *
	 * @return void
	 */
	public function run(): void {
		$settings = Settings::get();
		if ( empty( $settings['index'] ) ) {
			return;
		}
		$state = $this->state();
		try {
			if ( 'building' === $state['phase'] ) {
				$state = $this->build_batch( $state, $settings );
			}
			$state = $this->queue_batch( $state, $settings );
		} catch ( EngineError $error ) {
			$state['error']    = $error->reason;
			$state['error_at'] = time();
			if ( 'index_full' === $error->reason ) {
				$state['phase'] = 'idle';
			}
			$this->save( $state );
			if ( 'building' === $state['phase'] || $this->queued() ) {
				$this->schedule( self::RETRY );
			}

			return;
		}
		$state['error'] = '';
		$this->save( $state );
		if ( 'building' === $state['phase'] || $this->queued() ) {
			$this->schedule( 1 );
		}
	}

	/**
	 * The next posts after the cursor.
	 *
	 * @param array<string, mixed> $state    The state.
	 * @param array<string, mixed> $settings The settings.
	 * @return array<string, mixed>
	 * @throws EngineError When the service refuses the batch; the cursor stays.
	 */
	private function build_batch( array $state, array $settings ): array {
		global $wpdb;
		if ( 0 === $state['cursor'] ) {
			Document::learn_boilerplate( $settings );
		}
		$types = array_map( 'sanitize_key', (array) $settings['post_types'] );
		if ( empty( $types ) ) {
			$state['phase'] = 'idle';

			return $state;
		}
		$in  = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a keyset page of 32 ids; WP_Query has no "id after".
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the array fills every placeholder.
				"SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$in}) ORDER BY ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is placeholders only.
				array_merge( array( (int) $state['cursor'] ), $types, array( self::BATCH ) )
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		$this->send( $ids, $settings, $state );
		$state['sent'] += count( $ids );
		if ( ! empty( $ids ) ) {
			$state['cursor'] = (int) end( $ids );
		}
		if ( count( $ids ) < self::BATCH ) {
			$state['phase']    = 'idle';
			$state['built_at'] = time();
		}

		return $state;
	}

	/**
	 * The queued posts: up to a batch of saved ones and up to 500 removed ones.
	 *
	 * @param array<string, mixed> $state    The state.
	 * @param array<string, mixed> $settings The settings.
	 * @return array<string, mixed>
	 * @throws EngineError When the service refuses; the ids go back in the queue.
	 */
	private function queue_batch( array $state, array $settings ): array {
		$queue  = $this->queue();
		$upsert = array_slice( array_keys( $queue['upsert'] ), 0, self::BATCH );
		$remove = array_slice( array_keys( $queue['remove'] ), 0, 500 );
		if ( empty( $upsert ) && empty( $remove ) ) {
			return $state;
		}
		foreach ( $upsert as $id ) {
			unset( $queue['upsert'][ $id ] );
		}
		foreach ( $remove as $id ) {
			unset( $queue['remove'][ $id ] );
		}
		update_option( self::QUEUE_OPTION, $queue, false );
		try {
			$this->send( $upsert, $settings, $state );
			if ( ! empty( $remove ) ) {
				$state['items'] = (int) ( $this->client()->remove( $remove )['items'] ?? $state['items'] );
			}
		} catch ( EngineError $error ) {
			foreach ( $upsert as $id ) {
				$this->enqueue( 'upsert', (int) $id );
			}
			foreach ( $remove as $id ) {
				$this->enqueue( 'remove', (int) $id );
			}
			throw $error;
		}

		return $state;
	}

	/**
	 * Send these posts: the ones a visitor can find as items, the others as removals.
	 *
	 * @param int[]                $ids      The post ids.
	 * @param array<string, mixed> $settings The settings.
	 * @param array<string, mixed> $state    The state, whose item count is updated.
	 * @return void
	 * @throws EngineError When the service refuses.
	 */
	private function send( array $ids, array $settings, array &$state ): void {
		$items = array();
		$gone  = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && Document::indexable( $post, $settings ) ) {
				$items[] = Document::item( $post, $settings );
			} else {
				$gone[] = (int) $id;
			}
		}
		if ( ! empty( $items ) ) {
			$state['items'] = (int) ( $this->client()->items( $items )['items'] ?? $state['items'] );
		}
		if ( ! empty( $gone ) ) {
			$state['items'] = (int) ( $this->client()->remove( $gone )['items'] ?? $state['items'] );
		}
	}

	/**
	 * Put an id in the queue; a queue over its cap becomes a full build.
	 *
	 * @param string $which   upsert or remove.
	 * @param int    $post_id The post id.
	 * @return void
	 */
	private function enqueue( string $which, int $post_id ): void {
		$queue = $this->queue();
		$other = 'upsert' === $which ? 'remove' : 'upsert';
		unset( $queue[ $other ][ $post_id ] );
		$queue[ $which ][ $post_id ] = 1;
		if ( count( $queue['upsert'] ) + count( $queue['remove'] ) > self::QUEUE_MAX ) {
			$queue['upsert'] = array();
			update_option( self::QUEUE_OPTION, $queue, false );
			$this->rebuild();

			return;
		}
		update_option( self::QUEUE_OPTION, $queue, false );
		$this->schedule( 1 );
	}

	/**
	 * The queue.
	 *
	 * @return array{upsert: array<int, int>, remove: array<int, int>}
	 */
	private function queue(): array {
		$queue = get_option( self::QUEUE_OPTION, array() );
		$queue = is_array( $queue ) ? $queue : array();

		return array(
			'upsert' => is_array( $queue['upsert'] ?? null ) ? $queue['upsert'] : array(),
			'remove' => is_array( $queue['remove'] ?? null ) ? $queue['remove'] : array(),
		);
	}

	/**
	 * Whether anything waits in the queue.
	 *
	 * @return bool
	 */
	public function queued(): bool {
		$queue = $this->queue();

		return ! empty( $queue['upsert'] ) || ! empty( $queue['remove'] );
	}

	/**
	 * One run after `$delay` seconds, unless one is already planned.
	 *
	 * @param int $delay Seconds.
	 * @return void
	 */
	private function schedule( int $delay ): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK );
		}
	}

	/**
	 * Store the state, never autoloaded.
	 *
	 * @param array<string, mixed> $state The state.
	 * @return void
	 */
	private function save( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * The client.
	 *
	 * @return Client
	 */
	public function client(): Client {
		return $this->client;
	}
}

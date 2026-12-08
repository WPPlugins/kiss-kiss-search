<?php
/**
 * Plugin Name: Kiss Kiss Search
 * Description: A search box with an optional chat: visitors describe what they want in plain words and get your own products or posts back.
 * Version: 1.1.0
 * Author: Slava Vasenin
 * Author URI: https://vasenin.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kiss-kiss-search
 * Domain Path: /languages/
 * Requires at least: 6.7
 * Requires PHP: 8.1
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

defined( 'ABSPATH' ) || exit;

define( 'VSCM_KKS_VERSION', '1.1.0' );
define( 'VSCM_KKS_FILE', __FILE__ );

// The connection to the Kiss Kiss service, shared by every Kiss Kiss plugin: the newest copy runs.
require_once __DIR__ . '/connect/load.php';

if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
} elseif ( ! class_exists( Container::class ) ) {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'Vscm\\KissKissSearch\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

/**
 * Create the plugin instance and build its services.
 *
 * @return Plugin
 */
function plugin(): Plugin {
	static $plugin;
	if ( ! $plugin ) {
		$container = new Container();
		$plugin    = new Plugin( $container );
		$container->set( Index\Client::class, new Index\Client() );
		$plugin->add_service( Index\Sync::class, new Index\Sync( $container->get( Index\Client::class ) ) );
		$plugin->add_service( Index\Search::class, new Index\Search( $container->get( Index\Sync::class ), $container->get( Index\Client::class ) ) );
		$plugin->add_service( Rest::class, new Rest( $container->get( Index\Search::class ) ) );
		$plugin->add_service( Frontend::class, new Frontend() );
		$plugin->add_service( Admin::class, new Admin( $container->get( Index\Sync::class ) ) );
		/**
		 * Lets an extension register its own services, once the plugin's are in place and before start.
		 *
		 * @param Plugin $plugin The plugin.
		 */
		do_action( 'vscm_kks_services', $plugin );
	}

	return $plugin;
}

/**
 * Load the plugin on hook.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		plugin()->start();
	}
);

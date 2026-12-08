<?php
/**
 * Initable/Executable interface
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress plugin initable interface.
 */
interface InitableInterface {
	/**
	 * Add WP actions/filters on start
	 *
	 * @return void
	 */
	public function init();
}

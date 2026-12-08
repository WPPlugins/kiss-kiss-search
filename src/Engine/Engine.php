<?php
/**
 * An engine turns a chat message into a raw search plan.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Engine;

defined( 'ABSPATH' ) || exit;

interface Engine {

	/**
	 * The raw plan for a context; the caller cleans it with Planner::sanitize().
	 *
	 * @param array<string, mixed> $context From Planner::context().
	 * @return array<string, mixed>
	 * @throws EngineError When no plan comes back.
	 */
	public function plan( array $context ): array;
}

<?php
/**
 * Anything that stops an engine from planning; the chat then runs a plain keyword search.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * An engine failure with a short code (`config`, `transport`, `quota_exhausted`, `bad_response`, an HTTP status).
 */
final class EngineError extends \RuntimeException {

	/**
	 * The failure's code.
	 *
	 * @var string
	 */
	public string $reason;

	/**
	 * Make one.
	 *
	 * @param string $reason  The code.
	 * @param string $message What happened, for the log.
	 */
	public function __construct( string $reason, string $message ) {
		parent::__construct( $message );
		$this->reason = $reason;
	}
}

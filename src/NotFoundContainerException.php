<?php
/**
 * Not found container exception.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

use Psr\Container\NotFoundExceptionInterface;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin container
 */
class NotFoundContainerException extends InvalidArgumentException implements NotFoundExceptionInterface {

}

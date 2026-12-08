<?php
/**
 * Container exception.
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch;

use Psr\Container\ContainerExceptionInterface;
use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin container
 */
class ContainerException extends Exception implements ContainerExceptionInterface {

}

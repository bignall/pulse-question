<?php
/**
 * A failed call to the Anthropic API.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Claude;

final class ApiException extends \RuntimeException {

	/**
	 * @param string $message API error message, or the network error.
	 * @param int    $status  HTTP status, 0 when the API couldn't be reached.
	 * @param string $type    API error type, such as "overloaded_error".
	 */
	public function __construct( string $message, public readonly int $status, public readonly string $type = '' ) {
		parent::__construct( $message );
	}
}

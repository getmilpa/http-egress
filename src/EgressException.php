<?php

/**
 * This file is part of milpa/http-egress.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/http-egress
 */

declare(strict_types=1);

namespace Milpa\HttpEgress;

use Psr\Http\Client\ClientExceptionInterface;

/** A policy or protocol failure. Messages contain no remote data. */
class EgressException extends \RuntimeException implements ClientExceptionInterface
{
}

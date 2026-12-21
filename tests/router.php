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

namespace Milpa\HttpEgress\Tests;

/** Local PHP development server fixture, with no outbound calls. */
if (PHP_SAPI !== 'cli-server') {
    exit(1);
}
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
switch ($uri) {
    case '/hop':
        header('Location: /end', true, 302);
        echo 'first';
        break;
    case '/limit':
        echo '0123456789';
        break;
    case '/slow':
        sleep(4);
        echo 'late';
        break;
    case '/fields':
        header('X-Pad: ' . str_repeat('x', 40000));
        header('X-Extra: ' . str_repeat('y', 30000));
        break;
    default:
        header('X-Reply: one', false);
        header('X-Reply: two', false);
        echo json_encode([
            'authority' => $_SERVER['HTTP_HOST'] ?? '',
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'resource' => $uri,
            'marker' => $_SERVER['HTTP_X_MARKER'] ?? '',
            'removed' => $_SERVER['HTTP_X_REMOVE'] ?? '',
            'proxy' => $_SERVER['HTTP_PROXY_AUTHORIZATION'] ?? '',
            'length' => $_SERVER['CONTENT_LENGTH'] ?? '',
            'body' => file_get_contents('php://input'),
        ], JSON_THROW_ON_ERROR);
}

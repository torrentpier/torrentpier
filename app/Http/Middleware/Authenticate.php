<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TorrentPier\Legacy\Common\User;

/**
 * Requires an authenticated user to access the route.
 * Redirects guests to the login page with return URL.
 */
readonly class Authenticate implements MiddlewareInterface
{
    public function __construct(
        private User $user,
    ) {}

    public function process(
        ServerRequestInterface  $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        if (!$this->user->data['session_logged_in']) {
            $uri = $request->getUri();
            $path = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
            $loginUrl = '/login?redirect=' . rawurlencode($path);

            return new RedirectResponse($loginUrl);
        }

        return $handler->handle($request);
    }
}

<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use Illuminate\Contracts\Container\BindingResolutionException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TorrentPier\Helpers\CronHelper;

readonly class EnsureBoardEnabled implements MiddlewareInterface
{
    /**
     * @throws BindingResolutionException
     */
    public function process(
        ServerRequestInterface  $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $path = rtrim($request->getUri()->getPath(), '/');
        $isManageAdmin = str_ends_with($path, '/api/ajax/manage-admin');

        if (config()->get('board_disable')) {
            if (IS_ADMIN && $isManageAdmin) {
                return $handler->handle($request);
            }

            return new JsonResponse([
                'error_code' => E_AJAX_GENERAL_ERROR,
                'error_msg' => __('BOARD_DISABLE'),
            ], 503);
        }

        if (files()->isFile(BB_DISABLED)) {
            if ($isManageAdmin) {
                return $handler->handle($request);
            }

            CronHelper::releaseDeadlock();

            return new JsonResponse([
                'error_code' => E_AJAX_GENERAL_ERROR,
                'error_msg' => __('BOARD_DISABLE_CRON'),
            ], 503);
        }

        return $handler->handle($request);
    }
}

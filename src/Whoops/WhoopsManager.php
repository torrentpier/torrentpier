<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Whoops;

use Bugsnag\Client;
use jacklul\MonologTelegramHandler\TelegramFormatter;
use jacklul\MonologTelegramHandler\TelegramHandler;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\BrowserConsoleHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Throwable;
use Whoops\Handler\PlainTextHandler;
use Whoops\Run;

/**
 * Whoops Error Handler Manager
 *
 * Initializes Whoops for error display.
 * Integrates with Monolog for logging and external services (Telegram, Bugsnag).
 */
class WhoopsManager
{
    public private(set) Run $whoops;
    private bool $initialized = false;

    public function __construct()
    {
        $this->whoops = new Run;
    }

    /**
     * Initialize and register Whoops handlers
     */
    public function init(): self
    {
        if ($this->initialized) {
            return $this;
        }

        if ($this->isDebugEnabled()) {
            $this->registerPrettyPageHandler();
            $this->registerBrowserConsoleHandler();
        } else {
            $this->registerPlaceholderHandler();
        }

        $this->registerFileLogger();

        if (!app()->isDebug()) {
            $this->registerTelegramHandler();
            $this->registerBugsnagHandler();
        }

        $this->whoops->register();
        $this->initialized = true;

        return $this;
    }

    public function isDebugEnabled(): bool
    {
        return app()->isDebug();
    }

    /**
     * Pretty error page for debug mode
     */
    private function registerPrettyPageHandler(): void
    {
        $handler = new EnhancedPrettyPageHandler;

        $blacklist = config()->get('logging.whoops.blacklist', []);
        foreach ($blacklist as $key => $secrets) {
            foreach ($secrets as $secret) {
                $handler->blacklist($key, $secret);
            }
        }

        foreach ($blacklist['_ENV'] ?? [] as $secret) {
            $handler->blacklist('_SERVER', $secret);
        }

        foreach (['_ENV' => $_ENV, '_SERVER' => $_SERVER, '_POST' => $_POST] as $superglobal => $values) {
            foreach (array_keys($values) as $name) {
                if (\is_string($name) && preg_match('/PASS|SECRET|KEY|TOKEN/i', $name) === 1) {
                    $handler->blacklist($superglobal, $name);
                }
            }
        }

        $this->whoops->pushHandler($handler);
    }

    /**
     * Browser console logging for debug mode
     */
    private function registerBrowserConsoleHandler(): void
    {
        $handler = new PlainTextHandler;
        $handler->loggerOnly(true);
        $handler->setLogger(new Logger(
            APP_NAME,
            [new BrowserConsoleHandler()
                ->setFormatter(new LineFormatter(null, null, true))],
        ));
        $this->whoops->pushHandler($handler);
    }

    /**
     * Simple error placeholder for production
     */
    private function registerPlaceholderHandler(): void
    {
        $this->whoops->pushHandler(function ($e, $inspector, $run) {
            // Render the engine's themed error page via bb_die() so the user
            // sees a real header/footer instead of a bare placeholder line.
            $dispatch = function (string $message, int $status) use ($run): void {
                if (\function_exists('bb_die')) {
                    try {
                        bb_die($message, $status); // exits on success
                    } catch (Throwable) {
                        // Engine not bootstrapped enough; fall through to placeholder.
                    }
                }
                $run->sendHttpCode($status);
            };

            if ($e instanceof \League\Route\Http\Exception) {
                $status = $e->getStatusCode();
                $dispatch($status === 404 ? 'PAGE_NOT_FOUND' : config()->get('logging.whoops.error_message'), $status);
            } elseif ($e instanceof \Symfony\Component\HttpFoundation\Exception\BadRequestException) {
                // Strict InputBag throws on non-scalar/non-numeric — surface as 400, not 500.
                $dispatch('Bad request', 400);
            }

            echo config()->get('logging.whoops.error_message');
            if (config()->get('logging.whoops.show_error_details')) {
                echo '<hr/>Error: ' . $this->sanitizeErrorMessage($e->getMessage()) . '.';
            }
        });
    }

    /**
     * File logging
     */
    private function registerFileLogger(): void
    {
        if ((int)\ini_get('log_errors') !== 1) {
            return;
        }

        $handler = new PlainTextHandler;
        $handler->loggerOnly(true);
        $handler->setLogger(new Logger(
            APP_NAME,
            [new StreamHandler(WHOOPS_LOG_FILE)
                ->setFormatter(new LineFormatter(null, null, true))],
        ));
        $this->whoops->pushHandler($handler);
    }

    /**
     * Telegram notifications for production errors
     */
    private function registerTelegramHandler(): void
    {
        if (!config()->get('services.telegram.enabled')) {
            return;
        }

        $handler = new PlainTextHandler;
        $handler->loggerOnly(true);
        $handler->setLogger(new Logger(
            APP_NAME,
            [new TelegramHandler(
                config()->get('services.telegram.token'),
                (int)config()->get('services.telegram.chat_id'),
                timeout: (int)config()->get('services.telegram.timeout'),
            )->setFormatter(new TelegramFormatter)],
        ));
        $this->whoops->pushHandler($handler);
    }

    /**
     * Bugsnag error tracking for production
     */
    private function registerBugsnagHandler(): void
    {
        if (!config()->get('services.bugsnag.enabled')) {
            return;
        }

        $bugsnag = Client::make(config()->get('services.bugsnag.api_key'));
        $this->whoops->pushHandler(function ($e) use ($bugsnag) {
            $bugsnag->notifyException($e);
        });
    }

    /**
     * Sanitize an error message to hide sensitive information
     */
    private function sanitizeErrorMessage(string $message): string
    {
        $patterns = [
            '/password[\s=:\'\"]+[^\s\'\"]+/i' => 'password=***',
            '/passwd[\s=:\'\"]+[^\s\'\"]+/i' => 'passwd=***',
            '/pwd[\s=:\'\"]+[^\s\'\"]+/i' => 'pwd=***',
            '/[a-z]:\\\\[^\s]+/i' => '***\\***',
            '/\/[a-z0-9_\-\/]+\/(public|src|library|vendor)\/[^\s]+/i' => '***/$1/***',
            '/api[_-]?key[\s=:\'\"]+[^\s\'\"]+/i' => 'api_key=***',
            '/token[\s=:\'\"]+[^\s\'\"]+/i' => 'token=***',
            '/mysql:\/\/[^@]+@[^\s]+/' => 'mysql://***:***@***',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $message = preg_replace($pattern, $replacement, $message);
        }

        return htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    }
}

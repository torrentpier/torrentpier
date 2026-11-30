<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace App\Bootstrap;

use Dotenv\Dotenv;
use TorrentPier\Application;

/**
 * Load environment variables and define base constants
 *
 * This bootstrapper handles:
 * - GLOBALS injection protection
 * - Base time constants (TIMESTART, TIMENOW)
 * - Path constants (BB_PATH, BB_ROOT)
 * - Application constants from defines.php (storage paths, table names, etc.)
 * - Security headers (X-Frame-Options)
 * - Timezone configuration (UTC)
 * - Environment variables from .env file
 */
class LoadEnvironmentVariables
{
    /**
     * Bootstrap the environment
     */
    public function bootstrap(Application $app): void
    {
        // Protection against GLOBALS injection attack
        if (isset($_REQUEST['GLOBALS'])) {
            die();
        }

        // Base time constants
        if (!\defined('TIMESTART')) {
            \define('TIMESTART', microtime(true));
            \define('TIMENOW', time());
            \define('BB_PATH', $app->basePath());
        }

        // BB_ROOT for legacy compatibility (used as a security guard in legacy files)
        if (!\defined('BB_ROOT')) {
            \define('BB_ROOT', './');
        }

        // Load constant definitions (paths, table names, etc.)
        require_once $app->basePath('library/defines.php');

        // Security headers (only for HTTP requests)
        if (!$app->runningInConsole()) {
            header('X-Frame-Options: SAMEORIGIN');
        }

        // Timezone
        date_default_timezone_set('UTC');

        $dotenv = Dotenv::createMutable($app->basePath());
        $dotenv->safeLoad();

        $hasDbHost = ($_ENV['DB_HOST'] ?? '') !== '' || (getenv('DB_HOST') ?: '') !== '';
        $hasDbDatabase = ($_ENV['DB_DATABASE'] ?? '') !== '' || (getenv('DB_DATABASE') ?: '') !== '';

        if (!$app->runningInConsole() && !is_file($app->basePath('.env')) && !$hasDbHost && !$hasDbDatabase) {
            die('Setup required: Run <code>php bull app:install</code> to configure TorrentPier');
        }
    }
}

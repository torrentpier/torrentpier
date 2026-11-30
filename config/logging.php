<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

return [
    'whoops' => [
        'error_message' => 'Sorry, something went wrong. Drink coffee and come back after some time...',
        'show_error_details' => false,
        'blacklist' => [
            '_COOKIE' => ['bb_t', 'bb_u', 'bb_data', 'bb_sid', 'bb_2fa_reauth'],
            '_POST' => ['login_password', 'cur_pass', 'new_pass', 'cfm_pass', 'password', 'user_password'],
            '_SERVER' => [
                'PHP_AUTH_PW',
                'HTTP_AUTHORIZATION',
                'HTTP_COOKIE',
                'REMOTE_ADDR',
                'DB_PASSWORD',
                'DB_ROOT_PASSWORD',
                'MAIL_PASSWORD',
                'APP_KEY',
                'TOTP_ENCRYPTION_KEY',
                'REDIS_PASSWORD',
                'TELEGRAM_BOT_TOKEN',
                'BUGSNAG_API_KEY',
                'IP2COUNTRY_TOKEN',
            ],
            '_ENV' => [
                'DB_PASSWORD',
                'DB_ROOT_PASSWORD',
                'MAIL_PASSWORD',
                'APP_KEY',
                'TOTP_ENCRYPTION_KEY',
                'REDIS_PASSWORD',
                'TELEGRAM_BOT_TOKEN',
                'BUGSNAG_API_KEY',
                'IP2COUNTRY_TOKEN',
            ],
        ],
    ],
    'debug' => [
        'enable' => env('APP_DEBUG', false),
        'panels' => [
            'performance' => true,
            'database' => true,
            'cache' => true,
            'template' => true,
        ],
        'max_query_length' => 500,
    ],
    'log_redirects' => true,
    'log_days_keep' => 365,
];

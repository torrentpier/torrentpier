<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!defined('BB_ROOT')) {
    die(basename(__FILE__));
}

// Storage paths
define('STORAGE_DIR', BB_PATH . '/storage');
define('STORAGE_PUBLIC_DIR', STORAGE_DIR . '/app/public');
define('STORAGE_PRIVATE_DIR', STORAGE_DIR . '/app/private');

// Public storage (web-accessible via symlink public/storage)
define('AVATARS_DIR', STORAGE_PUBLIC_DIR . '/avatars');
define('SITEMAP_DIR', STORAGE_PUBLIC_DIR . '/sitemap');

// Private storage (not web-accessible)
define('UPLOADS_DIR', STORAGE_PRIVATE_DIR . '/uploads');

// Framework storage (cache, templates, triggers)
define('FRAMEWORK_DIR', STORAGE_DIR . '/framework');
define('CACHE_DIR', FRAMEWORK_DIR . '/cache');
define('TEMPLATES_CACHE_DIR', FRAMEWORK_DIR . '/templates');
define('TRIGGERS_DIR', FRAMEWORK_DIR . '/triggers');
define('AJAX_HTML_DIR', FRAMEWORK_DIR . '/cache/ajax_html/');

// Logs
define('LOG_DIR', STORAGE_DIR . '/logs');

// Library paths
define('AJAX_DIR', BB_PATH . '/library/ajax');
define('CFG_DIR', BB_PATH . '/config');
define('INC_DIR', BB_PATH . '/library/includes');
define('UCP_DIR', BB_PATH . '/library/includes/ucp');

// Assets (public web root)
define('PUBLIC_DIR', BB_PATH . '/public');
define('ASSETS_DIR', PUBLIC_DIR . '/assets');
define('ASSETS_PATH', '/assets');  // URL path for assets

// Updated paths for the new structure
define('IMAGES_DIR', ASSETS_DIR . '/images');
define('TEMPLATES_DIR', BB_PATH . '/resources/views');

// Languages
define(
    'LANG_ROOT_DIR',
    file_exists(BB_PATH . '/vendor/torrentpier/translations/languages/')
        ? BB_PATH . '/vendor/torrentpier/translations/languages/'
        : BB_PATH . '/library/language/',
);

// System
define('APP_NAME', 'TorrentPier');
define('DEFAULT_CHARSET', 'UTF-8');

// Templates
define('ADMIN_TPL_DIR', TEMPLATES_DIR . '/admin/');

// Debug
define('SQL_LOG_ERRORS', true); // log SQL errors
define('SQL_BB_LOG_NAME', 'sql_error_bb'); // mysql log filename (Board)
define('SQL_TR_LOG_NAME', 'sql_error_tr'); // mysql log filename (Tracker)
define('SQL_CALC_QUERY_TIME', true); // for stats
define('SQL_LOG_SLOW_QUERIES', true); // log sql slow queries
define('SQL_SLOW_QUERY_TIME', 10); // slow query in seconds
define('SQL_PREPEND_SRC', true); // prepend source file to sql query

// Log options
define('LOG_EXT', 'log'); // log file extension
define('LOG_SEPR', ' | ');
define('LOG_LF', "\n");
define('LOG_MAX_SIZE', 1048576); // bytes

// Error reporting
ini_set('error_reporting', E_ALL); // PHP error reporting mode | https://www.php.net/manual/en/errorfunc.constants.php
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
define('MYSQLI_ERROR_REPORTING', MYSQLI_REPORT_ERROR); // MySQL error reporting mode | https://www.php.net/manual/mysqli-driver.report-mode.php
ini_set('log_errors', 1); // Enable logging (For native & Whoops)
ini_set('error_log', LOG_DIR . '/php_errors.log'); // path to log file enabled only if log_errors == 1 (native)
define('WHOOPS_LOG_FILE', LOG_DIR . '/php_whoops.log'); // log file enabled only if log_errors == 1 and APP_DEBUG == true (whoops)

// Triggers
define('BB_ENABLED', TRIGGERS_DIR . '/$on');
define('BB_DISABLED', TRIGGERS_DIR . '/$off');
define('CRON_ALLOWED', TRIGGERS_DIR . '/cron_allowed');
define('CRON_RUNNING', TRIGGERS_DIR . '/cron_running');

// Migrations table
define('BB_MIGRATIONS', 'bb_migrations');

// Tracker shared constants
define('BB_BT_TORRENTS', 'bb_bt_torrents');
define('BB_BT_TRACKER', 'bb_bt_tracker');
define('BB_BT_TRACKER_SNAP', 'bb_bt_tracker_snap');
define('BB_BT_USERS', 'bb_bt_users');
define('BB_USERS', 'bb_users');
define('BT_AUTH_KEY_LENGTH', 20); // Passkey length

// Torrents (reserved: -1)
define('TOR_NOT_APPROVED', 0);
define('TOR_CLOSED', 1);
define('TOR_APPROVED', 2);
define('TOR_NEED_EDIT', 3);
define('TOR_NO_DESC', 4);
define('TOR_DUP', 5);
define('TOR_CLOSED_CPHOLD', 6);
define('TOR_CONSUMED', 7);
define('TOR_DOUBTFUL', 8);
define('TOR_CHECKING', 9);
define('TOR_TMP', 10);
define('TOR_PREMOD', 11);
define('TOR_REPLENISH', 12);

// Torrent types (Gold / Silver)
define('TOR_TYPE_DEFAULT', 0);
define('TOR_TYPE_GOLD', 1);
define('TOR_TYPE_SILVER', 2);

// DL-statuses
define('DL_STATUS_RELEASER', -1);
define('DL_STATUS_DOWN', 0);
define('DL_STATUS_COMPLETE', 1);
define('DL_STATUS_CANCEL', 3);
define('DL_STATUS_WILL', 4);

// Cron
define('CRON_LOG_ENABLED', true); // global ON/OFF
define('CRON_FORCE_LOG', false); // always log regardless of job settings
define('CRON_DIR', INC_DIR . '/cron/');
define('CRON_JOB_DIR', CRON_DIR . 'jobs/');
define('CRON_LOG_DIR', 'cron'); // inside LOG_DIR
define('CRON_LOG_FILE', 'cron'); // without ext

// Session variables
define('ONLY_NEW_POSTS', 1);
define('ONLY_NEW_TOPICS', 2);

// User UIDs
define('GUEST_UID', -1);
define('BOT_UID', -746);

// User Levels
define('DELETED', -1);
define('USER', 0);
define('ADMIN', 1);
define('MOD', 2);
define('GROUP_MEMBER', 20);
define('CP_HOLDER', 25);
define('EXCLUDED_USERS', implode(',', [GUEST_UID, BOT_UID]));
if (!defined('EXCLUDED_USERS_CSV')) {
    define('EXCLUDED_USERS_CSV', EXCLUDED_USERS);
}

// Ratio limits
define('TR_RATING_LIMITS', true); // ON/OFF - Enable/disable ratio-based restrictions (download limits, warnings)
define('MIN_DL_FOR_RATIO', 10737418240); // 10 GB in bytes, 0 - disable
define('RATIO_LIMITS_ENABLED', TR_RATING_LIMITS && MIN_DL_FOR_RATIO > 0);

// Statistics display
define('SHOW_BT_STATS', true); // ON/OFF - Show BitTorrent statistics (upload/download/ratio display)

defined('USER_ACTIVATION_NONE') || define('USER_ACTIVATION_NONE', 0);
defined('USER_ACTIVATION_SELF') || define('USER_ACTIVATION_SELF', 1);

defined('GROUP_OPEN') || define('GROUP_OPEN', 0);
defined('GROUP_CLOSED') || define('GROUP_CLOSED', 1);
defined('GROUP_HIDDEN') || define('GROUP_HIDDEN', 2);

defined('FORUM_UNLOCKED') || define('FORUM_UNLOCKED', 0);
defined('FORUM_LOCKED') || define('FORUM_LOCKED', 1);

defined('TOPIC_UNLOCKED') || define('TOPIC_UNLOCKED', 0);
defined('TOPIC_LOCKED') || define('TOPIC_LOCKED', 1);
defined('TOPIC_MOVED') || define('TOPIC_MOVED', 2);

defined('TOPIC_WATCH_NOTIFIED') || define('TOPIC_WATCH_NOTIFIED', 1);
defined('TOPIC_WATCH_UNNOTIFIED') || define('TOPIC_WATCH_UNNOTIFIED', 0);

defined('POST_NORMAL') || define('POST_NORMAL', 0);
defined('POST_STICKY') || define('POST_STICKY', 1);
defined('POST_ANNOUNCE') || define('POST_ANNOUNCE', 2);

defined('SEARCH_TYPE_POST') || define('SEARCH_TYPE_POST', 0);
defined('SEARCH_TYPE_TRACKER') || define('SEARCH_TYPE_TRACKER', 1);

defined('E_AJAX_GENERAL_ERROR') || define('E_AJAX_GENERAL_ERROR', 1000);
defined('E_AJAX_NEED_LOGIN') || define('E_AJAX_NEED_LOGIN', 1001);

defined('PRIVMSGS_READ_MAIL') || define('PRIVMSGS_READ_MAIL', 0);
defined('PRIVMSGS_NEW_MAIL') || define('PRIVMSGS_NEW_MAIL', 1);
defined('PRIVMSGS_SENT_MAIL') || define('PRIVMSGS_SENT_MAIL', 2);
defined('PRIVMSGS_SAVED_IN_MAIL') || define('PRIVMSGS_SAVED_IN_MAIL', 3);
defined('PRIVMSGS_SAVED_OUT_MAIL') || define('PRIVMSGS_SAVED_OUT_MAIL', 4);
defined('PRIVMSGS_UNREAD_MAIL') || define('PRIVMSGS_UNREAD_MAIL', 5);
defined('HAVE_UNREAD_PM') || define('HAVE_UNREAD_PM', 1);
defined('HAVE_NEW_PM') || define('HAVE_NEW_PM', 2);

defined('POST_CAT_URL') || define('POST_CAT_URL', 'c');
defined('POST_FORUM_URL') || define('POST_FORUM_URL', 'f');
defined('POST_GROUPS_URL') || define('POST_GROUPS_URL', 'g');
defined('POST_POST_URL') || define('POST_POST_URL', 'p');
defined('POST_TOPIC_URL') || define('POST_TOPIC_URL', 't');
defined('POST_USERS_URL') || define('POST_USERS_URL', 'u');

defined('TOR_STATUS_NORMAL') || define('TOR_STATUS_NORMAL', 0);
defined('TOR_STATUS_FROZEN') || define('TOR_STATUS_FROZEN', 1);

defined('MALE') || define('MALE', 1);
defined('FEMALE') || define('FEMALE', 2);
defined('NOGENDER') || define('NOGENDER', 0);

defined('POLL_DELETED') || define('POLL_DELETED', 0);
defined('POLL_STARTED') || define('POLL_STARTED', 1);
defined('POLL_FINISHED') || define('POLL_FINISHED', 2);

defined('GROUP_AVATAR_MASK') || define('GROUP_AVATAR_MASK', 999000);

defined('BUF_TOPIC_VIEW') || define('BUF_TOPIC_VIEW', 'buf_topic_view');
defined('BUF_LAST_SEEDER') || define('BUF_LAST_SEEDER', 'buf_last_seeder');
defined('BB_AUTH_ACCESS_SNAP') || define('BB_AUTH_ACCESS_SNAP', 'bb_auth_access_snap');
defined('BB_AUTH_ACCESS') || define('BB_AUTH_ACCESS', 'bb_auth_access');
defined('BB_BANLIST') || define('BB_BANLIST', 'bb_banlist');
defined('BB_BT_DLSTATUS') || define('BB_BT_DLSTATUS', 'bb_bt_dlstatus');
defined('BB_BT_DLSTATUS_SNAP') || define('BB_BT_DLSTATUS_SNAP', 'bb_bt_dlstatus_snap');
defined('BB_BT_LAST_TORSTAT') || define('BB_BT_LAST_TORSTAT', 'bb_bt_last_torstat');
defined('BB_BT_LAST_USERSTAT') || define('BB_BT_LAST_USERSTAT', 'bb_bt_last_userstat');
defined('BB_BT_TORHELP') || define('BB_BT_TORHELP', 'bb_bt_torhelp');
defined('BB_BT_TORSTAT') || define('BB_BT_TORSTAT', 'bb_bt_torstat');
defined('BB_CATEGORIES') || define('BB_CATEGORIES', 'bb_categories');
defined('BB_CONFIG') || define('BB_CONFIG', 'bb_config');
defined('BB_CRON') || define('BB_CRON', 'bb_cron');
defined('BB_DISALLOW') || define('BB_DISALLOW', 'bb_disallow');
defined('BB_FORUMS') || define('BB_FORUMS', 'bb_forums');
defined('BB_GROUPS') || define('BB_GROUPS', 'bb_groups');
defined('BB_LOG') || define('BB_LOG', 'bb_log');
defined('BB_POLL_USERS') || define('BB_POLL_USERS', 'bb_poll_users');
defined('BB_POLL_VOTES') || define('BB_POLL_VOTES', 'bb_poll_votes');
defined('BB_POSTS_SEARCH') || define('BB_POSTS_SEARCH', 'bb_posts_search');
defined('BB_POSTS') || define('BB_POSTS', 'bb_posts');
defined('BB_POSTS_TEXT') || define('BB_POSTS_TEXT', 'bb_post_texts');
defined('BB_POSTS_HTML') || define('BB_POSTS_HTML', 'bb_posts_html');
defined('BB_PRIVMSGS') || define('BB_PRIVMSGS', 'bb_privmsgs');
defined('BB_PRIVMSGS_TEXT') || define('BB_PRIVMSGS_TEXT', 'bb_privmsgs_text');
defined('BB_RANKS') || define('BB_RANKS', 'bb_ranks');
defined('BB_SEARCH_REBUILD') || define('BB_SEARCH_REBUILD', 'bb_search_rebuild');
defined('BB_SEARCH') || define('BB_SEARCH', 'bb_search_results');
defined('BB_SESSIONS') || define('BB_SESSIONS', 'bb_sessions');
defined('BB_SMILIES') || define('BB_SMILIES', 'bb_smilies');
defined('BB_TOPIC_TPL') || define('BB_TOPIC_TPL', 'bb_topic_tpl');
defined('BB_TOPICS') || define('BB_TOPICS', 'bb_topics');
defined('BB_TOPICS_WATCH') || define('BB_TOPICS_WATCH', 'bb_topics_watch');
defined('BB_TORRENT_DL') || define('BB_TORRENT_DL', 'bb_torrent_dl');
defined('BB_USER_DL_DAY') || define('BB_USER_DL_DAY', 'bb_user_dl_day');
defined('BB_USER_GROUP') || define('BB_USER_GROUP', 'bb_user_group');
defined('BB_WORDS') || define('BB_WORDS', 'bb_words');
defined('BB_THX') || define('BB_THX', 'bb_thx');

defined('TORRENT_EXT') || define('TORRENT_EXT', 'torrent');
defined('TORRENT_EXT_ID') || define('TORRENT_EXT_ID', 8);
defined('TORRENT_MIMETYPE') || define('TORRENT_MIMETYPE', 'application/x-bittorrent');

defined('M3U_EXT') || define('M3U_EXT', 'm3u');
defined('M3U_EXT_ID') || define('M3U_EXT_ID', 14);

defined('TOPIC_DL_TYPE_NORMAL') || define('TOPIC_DL_TYPE_NORMAL', 0);
defined('TOPIC_DL_TYPE_DL') || define('TOPIC_DL_TYPE_DL', 1);

defined('SHOW_PEERS_COUNT') || define('SHOW_PEERS_COUNT', 1);
defined('SHOW_PEERS_NAMES') || define('SHOW_PEERS_NAMES', 2);
defined('SHOW_PEERS_FULL') || define('SHOW_PEERS_FULL', 3);

defined('SEARCH_ID_LENGTH') || define('SEARCH_ID_LENGTH', 12);
defined('ACTKEY_LENGTH') || define('ACTKEY_LENGTH', 32);
defined('SID_LENGTH') || define('SID_LENGTH', 20);
defined('LOGIN_KEY_LENGTH') || define('LOGIN_KEY_LENGTH', 32);
defined('USERNAME_MIN_LENGTH') || define('USERNAME_MIN_LENGTH', 3);
defined('USERNAME_MAX_LENGTH') || define('USERNAME_MAX_LENGTH', 30);
defined('USEREMAIL_MAX_LENGTH') || define('USEREMAIL_MAX_LENGTH', 230);
defined('PASSWORD_MIN_LENGTH') || define('PASSWORD_MIN_LENGTH', 8);
defined('PASSWORD_MAX_LENGTH') || define('PASSWORD_MAX_LENGTH', 128);

defined('PAGE_HEADER') || define('PAGE_HEADER', INC_DIR . '/page_header.php');
defined('PAGE_FOOTER') || define('PAGE_FOOTER', INC_DIR . '/page_footer.php');

defined('EMAIL_TYPE_HTML') || define('EMAIL_TYPE_HTML', 'text/html');
defined('EMAIL_TYPE_TEXT') || define('EMAIL_TYPE_TEXT', 'text/plain');

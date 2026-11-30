<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!empty($setmodules)) {
    $module['GENERAL']['CONFIGURATION'] = basename(__FILE__) . '?mode=config';
    $module['MODS']['CONFIGURATION'] = basename(__FILE__) . '?mode=config_mods';

    return;
}

$mode = request()->query->get('mode', 'config');
if (!in_array($mode, ['config', 'config_mods'], true)) {
    $mode = 'config';
}

$allowedConfigs = [
    'config' => [
        'sitename',
        'site_desc',
        'board_disable',
        'allow_autologin',
        'max_autologin_time',
        'max_poll_options',
        'flood_interval',
        'topics_per_page',
        'posts_per_page',
        'hot_threshold',
        'default_dateformat',
        'default_lang',
        'board_timezone',
        'max_login_attempts',
        'login_reset_time',
        'prune_enable',
        'allow_bbcode',
        'allow_smilies',
        'allow_sig',
        'max_sig_chars',
        'allow_namechange',
        'smilies_path',
    ],
    'config_mods' => [
        'magnet_links_enabled',
        'magnet_links_for_guests',
        'gender',
        'callseed',
        'tor_stats',
        'show_latest_news',
        'max_news_title',
        'latest_news_count',
        'latest_news_forum_id',
        'show_network_news',
        'max_net_title',
        'network_news_count',
        'network_news_forum_id',
        'whois_info',
        'show_mod_index',
        'show_board_start_index',
        'birthday_enabled',
        'birthday_max_age',
        'birthday_min_age',
        'birthday_check_day',
        'premod',
        'tor_comment',
        'seed_bonus_enabled',
        'seed_bonus_points',
        'seed_bonus_release',
        'seed_bonus_tor_size',
        'seed_bonus_user_regdate',
        'bonus_upload',
        'bonus_upload_price',
    ],
];

$submit = request()->isPost() && request()->post->has('submit');

$return_links = [
    'index' => '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>'),
    'config' => '<br /><br />' . sprintf(__('CLICK_RETURN_CONFIG'), '<a href="admin_board.php?mode=config">', '</a>'),
    'config_mods' => '<br /><br />' . sprintf(__('CLICK_RETURN_CONFIG_MODS'), '<a href="admin_board.php?mode=config_mods">', '</a>'),
];

/**
 * Pull all config data
 */
$sql = 'SELECT * FROM ' . BB_CONFIG;
if (!$result = DB()->sql_query($sql)) {
    bb_die('Could not query config information in admin_board');
} else {
    while ($row = DB()->sql_fetchrow($result)) {
        $config_name = $row['config_name'];
        $config_value = $row['config_value'];
        $default_config[$config_name] = $config_value;

        // These config values are arrays in the form (stored serialized in DB)
        $arrayConfigs = ['seed_bonus_points', 'seed_bonus_release', 'bonus_upload', 'bonus_upload_price'];
        $isAllowed = in_array($config_name, $allowedConfigs[$mode], true);

        if (in_array($config_name, $arrayConfigs, true)) {
            // Unserialize DB value for display, use POST array on submit
            $dbValue = [];
            if ($config_value !== '' && is_string($config_value) && str_starts_with($config_value, 'a:')) {
                $unserialized = unserialize($config_value, ['allowed_classes' => false]);
                if (is_array($unserialized)) {
                    $dbValue = $unserialized;
                }
            }
            $postAll = request()->post->all();
            $new[$config_name] = ($submit && $isAllowed && isset($postAll[$config_name]) && is_array($postAll[$config_name]))
                ? $postAll[$config_name]
                : $dbValue;
        } else {
            $new[$config_name] = ($submit && $isAllowed)
                ? request()->post->get($config_name, $default_config[$config_name])
                : $default_config[$config_name];
        }

        if ($submit && $isAllowed && $row['config_value'] != $new[$config_name]) {
            $valueToSave = $new[$config_name];
            if ($config_name === 'smilies_path') {
                $valueToSave = trim((string)$valueToSave, '/');
                if (!preg_match('#^assets(?:/[A-Za-z0-9._-]+)+$#', $valueToSave) || str_contains($valueToSave, '..')) {
                    bb_die('Invalid smilies path', 400);
                }
            } elseif (in_array($config_name, $arrayConfigs, true)) {
                $valueToSave = serialize(str_replace(',', '.', $new[$config_name]));
            }
            bb_update_config([$config_name => $valueToSave]);
        }
    }

    if ($submit) {
        bb_die(__('CONFIG_UPDATED') . $return_links[$mode] . $return_links['index'], 200);
    }
}

switch ($mode) {
    case 'config_mods':
        template()->assign_vars([
            'S_CONFIG_ACTION' => 'admin_board.php?mode=config_mods',
            'CONFIG_MODS' => true,

            'MAGNET_LINKS_ENABLED' => $new['magnet_links_enabled'],
            'MAGNET_LINKS_FOR_GUESTS' => $new['magnet_links_for_guests'],
            'GENDER' => $new['gender'],
            'CALLSEED' => $new['callseed'],
            'TOR_STATS' => $new['tor_stats'],
            'SHOW_LATEST_NEWS' => $new['show_latest_news'],
            'MAX_NEWS_TITLE' => htmlCHR((string)$new['max_news_title']),
            'LATEST_NEWS_COUNT' => htmlCHR((string)$new['latest_news_count']),
            'LATEST_NEWS_FORUM_ID' => htmlCHR((string)$new['latest_news_forum_id']),
            'SHOW_NETWORK_NEWS' => $new['show_network_news'],
            'MAX_NET_TITLE' => htmlCHR((string)$new['max_net_title']),
            'NETWORK_NEWS_COUNT' => htmlCHR((string)$new['network_news_count']),
            'NETWORK_NEWS_FORUM_ID' => htmlCHR((string)$new['network_news_forum_id']),
            'WHOIS_INFO' => htmlCHR((string)$new['whois_info']),
            'SHOW_MOD_INDEX' => $new['show_mod_index'],
            'SHOW_BOARD_START_INDEX' => $new['show_board_start_index'],
            'BIRTHDAY_ENABLED' => $new['birthday_enabled'],
            'BIRTHDAY_MAX_AGE' => htmlCHR((string)$new['birthday_max_age']),
            'BIRTHDAY_MIN_AGE' => htmlCHR((string)$new['birthday_min_age']),
            'BIRTHDAY_CHECK_DAY' => htmlCHR((string)$new['birthday_check_day']),
            'PREMOD' => $new['premod'],
            'TOR_COMMENT' => $new['tor_comment'],
            'SEED_BONUS_ENABLED' => $new['seed_bonus_enabled'],
            'SEED_BONUS_TOR_SIZE' => htmlCHR((string)$new['seed_bonus_tor_size']),
            'SEED_BONUS_USER_REGDATE' => htmlCHR((string)$new['seed_bonus_user_regdate']),
        ]);

        if ($new['seed_bonus_points'] && $new['seed_bonus_release']) {
            foreach ($new['seed_bonus_points'] as $i => $row) {
                if (!$row || empty($new['seed_bonus_release'][$i])) {
                    continue;
                }

                template()->assign_block_vars('seed_bonus', [
                    'RELEASE' => htmlCHR((string)$new['seed_bonus_release'][$i]),
                    'POINTS' => htmlCHR((string)$row),
                ]);
            }
        }

        if ($new['bonus_upload'] && $new['bonus_upload_price']) {
            foreach ($new['bonus_upload'] as $i => $row) {
                if (!$row || empty($new['bonus_upload_price'][$i])) {
                    continue;
                }

                template()->assign_block_vars('bonus_upload', [
                    'UP' => htmlCHR((string)$row),
                    'PRICE' => htmlCHR((string)$new['bonus_upload_price'][$i]),
                ]);
            }
        }
        break;

    default:
        template()->assign_vars([
            'S_CONFIG_ACTION' => 'admin_board.php?mode=config',
            'CONFIG' => true,

            'SITENAME' => htmlCHR((string)$new['sitename']),
            'CONFIG_SITE_DESCRIPTION' => htmlCHR((string)$new['site_desc']),
            'DISABLE_BOARD' => (bool)$new['board_disable'],
            'ALLOW_AUTOLOGIN' => (bool)$new['allow_autologin'],
            'AUTOLOGIN_TIME' => (int)$new['max_autologin_time'],
            'MAX_POLL_OPTIONS' => htmlCHR((string)$new['max_poll_options']),
            'FLOOD_INTERVAL' => htmlCHR((string)$new['flood_interval']),
            'TOPICS_PER_PAGE' => htmlCHR((string)$new['topics_per_page']),
            'POSTS_PER_PAGE' => htmlCHR((string)$new['posts_per_page']),
            'HOT_TOPIC' => htmlCHR((string)$new['hot_threshold']),
            'DEFAULT_DATEFORMAT' => htmlCHR((string)$new['default_dateformat']),
            'LANG_SELECT' => TorrentPier\Legacy\Common\Select::language($new['default_lang'], 'default_lang'),
            'TIMEZONE_SELECT' => TorrentPier\Legacy\Common\Select::timezone($new['board_timezone'], 'board_timezone'),
            'MAX_LOGIN_ATTEMPTS' => htmlCHR((string)$new['max_login_attempts']),
            'LOGIN_RESET_TIME' => htmlCHR((string)$new['login_reset_time']),
            'PRUNE_ENABLE' => (bool)$new['prune_enable'],
            'ALLOW_BBCODE' => (bool)$new['allow_bbcode'],
            'ALLOW_SMILIES' => (bool)$new['allow_smilies'],
            'ALLOW_SIG' => (bool)$new['allow_sig'],
            'SIG_SIZE' => htmlCHR((string)$new['max_sig_chars']),
            'ALLOW_NAMECHANGE' => (bool)$new['allow_namechange'],
            'SMILIES_PATH' => htmlCHR((string)$new['smilies_path']),
        ]);
        break;
}

print_page('admin_board.tpl', 'admin');

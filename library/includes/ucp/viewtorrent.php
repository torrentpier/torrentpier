<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!defined('IN_PROFILE')) {
    die(basename(__FILE__));
}

$releasing = $seeding = $leeching = [];
$releasing_count = $seeding_count = $leeching_count = 0;

// Auth
$excluded_forums_csv = user()->get_excluded_forums(AUTH_VIEW);
$not_auth_forums_sql = ($excluded_forums_csv) ? "
	AND f.forum_id NOT IN({$excluded_forums_csv})
	AND f.forum_parent NOT IN({$excluded_forums_csv})
" : '';

$sql = DB()->fetch_rowset('
	SELECT
		f.forum_id, f.forum_name, t.topic_title,
		p.post_anonymous,
		tor.tor_type, tor.size,
		sn.seeders, sn.leechers, tr.*
	FROM ' . BB_BT_TRACKER . ' tr
	INNER JOIN ' . BB_BT_TORRENTS . ' tor ON (tor.topic_id = tr.topic_id)
	INNER JOIN ' . BB_BT_TRACKER_SNAP . ' sn ON (sn.topic_id = tor.topic_id)
	INNER JOIN ' . BB_TOPICS . ' t ON (t.topic_id = tor.topic_id)
	INNER JOIN ' . BB_FORUMS . ' f ON (f.forum_id = t.forum_id)
	LEFT JOIN ' . BB_POSTS . " p ON (p.post_id = t.topic_first_post_id)
	WHERE tr.user_id = {$profiledata['user_id']}
			{$not_auth_forums_sql}
	GROUP BY tr.topic_id, tr.peer_hash
	ORDER BY f.forum_name, t.topic_title
");

foreach ($sql as $rowset) {
    $isAnonymousRelease = !empty($rowset['post_anonymous']) && !IS_AM && !$profile_user_id;
    if ($rowset['releaser'] && !$isAnonymousRelease) {
        $releasing[] = $rowset;
    } elseif ($rowset['seeder']) {
        $seeding[] = $rowset;
    } else {
        $leeching[] = $rowset;
    }
}

$releasedList = [];
if ($releasing) {
    foreach ($releasing as $i => $row) {
        $topic_title = $row['topic_title'];

        $releasedList[] = [
            'ROW_CLASS' => !($i % 2) ? 'row1' : 'row2',
            'FORUM_NAME' => htmlCHR($row['forum_name']),
            'TOPIC_TITLE' => ($row['update_time']) ? $topic_title : "<s>{$topic_title}</s>",
            'U_VIEW_FORUM' => FORUM_URL . $row['forum_id'],
            'U_VIEW_TOPIC' => TOPIC_URL . $row['topic_id'],
            'TOR_TYPE' => is_gold($row['tor_type']),
            'TOPIC_SEEDERS' => ($row['seeders']) ?: 0,
            'TOPIC_LEECHERS' => ($row['leechers']) ?: 0,
            'SPEED_UP' => ($row['speed_up']) ? humn_size($row['speed_up'], min: 'KB') . '/s' : '-',
        ];

        $releasing_count++;
    }
}

$seedList = [];
if ($seeding) {
    foreach ($seeding as $i => $row) {
        $topic_title = $row['topic_title'];

        $seedList[] = [
            'ROW_CLASS' => !($i % 2) ? 'row1' : 'row2',
            'FORUM_NAME' => htmlCHR($row['forum_name']),
            'TOPIC_TITLE' => ($row['update_time']) ? $topic_title : "<s>{$topic_title}</s>",
            'U_VIEW_FORUM' => FORUM_URL . $row['forum_id'],
            'U_VIEW_TOPIC' => TOPIC_URL . $row['topic_id'],
            'TOR_TYPE' => is_gold($row['tor_type']),
            'TOPIC_SEEDERS' => ($row['seeders']) ?: 0,
            'TOPIC_LEECHERS' => ($row['leechers']) ?: 0,
            'SPEED_UP' => ($row['speed_up']) ? humn_size($row['speed_up'], min: 'KB') . '/s' : '-',
        ];

        $seeding_count++;
    }
}

$leechList = [];
if ($leeching) {
    foreach ($leeching as $i => $row) {
        $compl_size = ($row['remain'] && $row['size'] && ($row['size'] > $row['remain'])) ? ($row['size'] - $row['remain']) : 0;
        $compl_perc = $compl_size ? floor($compl_size * 100 / $row['size']) : 0;
        $topic_title = $row['topic_title'];

        $leechList[] = [
            'ROW_CLASS' => !($i % 2) ? 'row1' : 'row2',
            'FORUM_NAME' => htmlCHR($row['forum_name']),
            'TOPIC_TITLE' => ($row['update_time']) ? $topic_title : "<s>{$topic_title}</s>",
            'U_VIEW_FORUM' => FORUM_URL . $row['forum_id'],
            'U_VIEW_TOPIC' => TOPIC_URL . $row['topic_id'],
            'COMPL_PERC' => $compl_perc,
            'TOR_TYPE' => is_gold($row['tor_type']),
            'TOPIC_SEEDERS' => ($row['seeders']) ?: 0,
            'TOPIC_LEECHERS' => ($row['leechers']) ?: 0,
            'SPEED_DOWN' => ($row['speed_down']) ? humn_size($row['speed_down'], min: 'KB') . '/s' : '-',
        ];

        $leeching_count++;
    }
}

template()->assign_vars([
    'SHOW_SEARCH_DL' => IS_AM || $profile_user_id,
    'USERNAME' => $profiledata['username'],
    'L_RELEASINGS' => __('RELEASING') . ': ' . (($releasing_count) ? "<b>{$releasing_count}</b>" : '0'),
    'L_SEEDINGS' => __('SEEDING') . ': ' . (($seeding_count) ? "<b>{$seeding_count}</b>" : '0'),
    'L_LEECHINGS' => __('LEECHING') . ': ' . (($leeching_count) ? "<b>{$leeching_count}</b>" : '0'),
    'USER_DLS' => $releasing_count || $seeding_count || $leeching_count,
    'RELEASED' => $releasedList,
    'SEED' => $seedList,
    'LEECH' => $leechList,
]);

<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!empty($setmodules)) {
    $module['FORUMS']['PRUNE'] = basename(__FILE__);

    return;
}

$all_forums = -1;
$pruned_total = 0;
$prune_performed = false;

if (request()->isPost() && request()->post->has('submit')) {
    $postAll = request()->post->all();
    $var = $postAll['f'] ?? null;
    if (!$var || !($f_selected = get_id_ary($var))) {
        bb_die(__('SELECT_FORUM'), 400);
    }
    if (!($var = request()->post->get('prunedays')) || !($prunedays = abs((int)$var))) {
        bb_die(__('NOT_DAYS'), 400);
    }

    $prunetime = TIMENOW - 86400 * $prunedays;
    $forum_csv = in_array($all_forums, $f_selected) ? $all_forums : implode(',', $f_selected);

    $where_sql = ($forum_csv != $all_forums) ? "WHERE forum_id IN({$forum_csv})" : '';

    $sql = 'SELECT forum_id, forum_name FROM ' . BB_FORUMS . " {$where_sql}";

    foreach (DB()->fetch_rowset($sql) as $i => $row) {
        $pruned_topics = TorrentPier\Legacy\Admin\Common::topic_delete('prune', $row['forum_id'], $prunetime, request()->post->has('prune_all_topic_types'));
        $pruned_total += $pruned_topics;
        $prune_performed = true;

        template()->assign_block_vars('pruned', [
            'ROW_CLASS' => !($i % 2) ? 'row1' : 'row2',
            'FORUM_NAME' => htmlCHR($row['forum_name']),
            'PRUNED_TOPICS' => $pruned_topics,
        ]);
    }
    if (!$prune_performed) {
        bb_die(__('NONE_SELECTED'), 400);
    }
    if (!$pruned_total) {
        bb_die(__('NO_SEARCH_MATCH'), 200);
    }
}

template()->assign_vars([
    'PRUNED_TOTAL' => $pruned_total,
    'S_PRUNE_ACTION' => basename(__FILE__),
    'SEL_FORUM' => get_forum_select('admin', 'f[]', null, 65, 16, '', $all_forums),
]);

print_page('admin_forum_prune.tpl', 'admin');

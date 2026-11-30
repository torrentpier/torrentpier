<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!empty($setmodules)) {
    $module['USERS']['BAN_MANAGEMENT'] = basename(__FILE__);

    return;
}

$submit = request()->isPost() && request()->post->has('submit');

if ($submit) {
    // Ban action
    if (!empty(request()->post->get('username'))) {
        if (!$this_userdata = get_userdata(request()->post->get('username'), true)) {
            bb_die(__('NO_USER_ID_SPECIFIED') . '<br /><br />' . sprintf(__('CLICK_RETURN_BANADMIN'), '<a href="admin_user_ban.php">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>'), 404);
        }

        $target_id = (int)$this_userdata['user_id'];
        if ($target_id === (int)user()->id) {
            bb_die(__('BAN_SELF_FORBIDDEN'), 403);
        }
        if (!IS_SUPER_ADMIN && isset(config()->get('auth.super_admins')[$target_id])) {
            bb_die(__('ONLY_FOR_SUPER_ADMIN'), 403);
        }

        if (!getBanInfo($target_id)) {
            $ban_reason = '';
            if (!empty(request()->post->get('ban_reason'))) {
                $ban_reason = trim(request()->post->get('ban_reason'));
            }
            $sql = 'INSERT INTO ' . BB_BANLIST . ' (ban_userid, ban_reason) VALUES (' . $target_id . ', "' . DB()->escape($ban_reason) . '")';
            if (!DB()->sql_query($sql)) {
                bb_die('Could not insert ban_userid info into database');
            }
        }
    }

    // Unban action
    $user_list = request()->getArray('unban_user');

    if (!empty($user_list)) {
        $where_sql = '';
        for ($i = 0, $iMax = count($user_list); $i < $iMax; $i++) {
            if ($user_list[$i] != -1) {
                $where_sql .= (($where_sql != '') ? ', ' : '') . (int)$user_list[$i];
            }
        }

        if ($where_sql != '') {
            $sql = 'DELETE FROM ' . BB_BANLIST . " WHERE ban_id IN ({$where_sql})";
            if (!DB()->sql_query($sql)) {
                bb_die('Could not delete ban info from database');
            }
        }
    }

    datastore()->update('ban_list');
    bb_die(__('BAN_UPDATE_SUCESSFUL') . '<br /><br />' . sprintf(__('CLICK_RETURN_BANADMIN'), '<a href="admin_user_ban.php">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>'), 200);
} else {
    template()->assign_vars(['S_BANLIST_ACTION' => 'admin_user_ban.php']);

    $select_userlist = '';
    foreach (getBanInfo() as $ban) {
        $select_userlist .= '<option value="' . $ban['ban_id'] . '">' . htmlspecialchars(get_username($ban['ban_userid']), ENT_QUOTES) . '</option>';
    }

    if ($select_userlist == '') {
        $select_userlist = '<option value="-1">' . __('NO_BANNED_USERS') . '</option>';
    }
    $select_userlist = '<select name="unban_user[]" multiple size="5">' . $select_userlist . '</select>';

    template()->assign_vars([
        'U_SEARCH_USER' => '/search?mode=searchuser',
        'S_UNBAN_USERLIST_SELECT' => $select_userlist,
        'S_BAN_ACTION' => 'admin_user_ban.php',
    ]);
}

print_page('admin_user_ban.tpl', 'admin');

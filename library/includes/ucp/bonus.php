<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

$user_id = (int)userdata('user_id');
$user_points = userdata('user_points');

if (config()->get('seed_bonus_enabled') && config()->get('bonus_upload') && config()->get('bonus_upload_price')) {
    $upload_row = @unserialize(config()->get('bonus_upload'), ['allowed_classes' => false]);
    $price_row = @unserialize(config()->get('bonus_upload_price'), ['allowed_classes' => false]);
    if (!is_array($upload_row) || !is_array($price_row)) {
        bb_die(__('EXCHANGE_NOT'));
    }
} else {
    bb_die(__('EXCHANGE_NOT'));
}

if (request()->post->has('bonus_id')) {
    $id = request()->post->getInt('bonus_id');

    if (!isset($upload_row[$id], $price_row[$id])) {
        bb_die(__('EXCHANGE_NOT'), 400);
    }

    $uploadGb = (float)$upload_row[$id];
    $points = (float)$price_row[$id];
    if ($uploadGb <= 0 || $points <= 0) {
        bb_die(__('EXCHANGE_NOT'), 400);
    }

    $btu = get_bt_userdata($user_id);
    if (!$btu) {
        bb_die(__('EXCHANGE_NOT'));
    }

    $upload = (int)round($uploadGb * 1024 * 1024 * 1024);

    if (userdata('user_points') < $points) {
        meta_refresh('/', 10);

        $message = __('BONUS_NOT_SUCCES') . '<br /><br /><a href="' . BONUS_URL . '">' . __('BONUS_RETURN') . '</a><br /><br /><a href="' . url()->member(userdata('user_id'), userdata('username')) . '">' . __('RETURN_PROFILE') . '</a><br /><br />' . sprintf(__('CLICK_RETURN_INDEX'), '<a href="' . FORUM_PATH . '">', '</a>');

        bb_die($message);
    }

    DB()->query('UPDATE ' . BB_BT_USERS . ' bu, ' . BB_USERS . " u
		SET
			bu.u_up_total   = bu.u_up_total + {$upload},
			u.user_points   = u.user_points - {$points}
		WHERE
			bu.user_id      = {$user_id}
			AND u.user_id   = bu.user_id
			AND u.user_points >= {$points}
	");

    if (DB()->affected_rows() <= 0) {
        meta_refresh('/', 10);

        $message = __('BONUS_NOT_SUCCES') . '<br /><br /><a href="' . BONUS_URL . '">' . __('BONUS_RETURN') . '</a><br /><br /><a href="' . url()->member(userdata('user_id'), userdata('username')) . '">' . __('RETURN_PROFILE') . '</a><br /><br />' . sprintf(__('CLICK_RETURN_INDEX'), '<a href="' . FORUM_PATH . '">', '</a>');

        bb_die($message);
    }

    CACHE('bb_cache')->rm('btu_' . $user_id);
    TorrentPier\Sessions::cache_rm_user_sessions($user_id);
    meta_refresh(BONUS_URL, 10);

    $message = sprintf(__('BONUS_SUCCES'), humn_size($upload));
    $message .= '<br /><br /><a href="' . BONUS_URL . '">' . __('BONUS_RETURN') . '</a><br /><br /><a href="' . url()->member(userdata('user_id'), userdata('username')) . '">' . __('RETURN_PROFILE') . '</a><br /><br />' . sprintf(__('CLICK_RETURN_INDEX'), '<a href="' . FORUM_PATH . '">', '</a>');

    bb_die($message);
} else {
    $bonusUpload = [];
    foreach ($price_row as $i => $price) {
        if (!$price || empty($upload_row[$i])) {
            continue;
        }
        $class = ($user_points >= $price) ? 'seed' : 'leech';

        $bonusUpload[] = [
            'ROW_CLASS' => !($i % 2) ? 'row2' : 'row1',
            'ID' => $i,
            'DESC' => sprintf(__('BONUS_UPLOAD_DESC'), humn_size($upload_row[$i] * 1024 * 1024 * 1024)),
            'PRICE' => sprintf(__('BONUS_UPLOAD_PRICE'), $class, sprintf('%.2f', $price)),
        ];
    }

    print_page('usercp_bonus.twig', variables: [
        'U_USER_PROFILE' => url()->member(userdata('user_id'), userdata('username')),
        'S_MODE_ACTION' => BONUS_URL,
        'PAGE_TITLE' => __('EXCHANGE_BONUS'),
        'MY_BONUS' => sprintf(__('MY_BONUS'), $user_points),
        'BONUS_UPLOAD' => $bonusUpload,
    ]);
}

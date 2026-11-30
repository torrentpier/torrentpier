<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!empty($setmodules)) {
    $module['USERS']['RANKS'] = basename(__FILE__);

    return;
}

if (request()->has('mode')) {
    $mode = request()->getString('mode');
} else {
    //
    // These could be entered via a form button
    //
    if (request()->post->has('add')) {
        $mode = 'add';
    } elseif (request()->post->has('save')) {
        $mode = 'save';
    } else {
        $mode = '';
    }
}

if ($mode == 'delete' && request()->post->has('cancel')) {
    $mode = '';
}

if ($mode != '') {
    $ranks_dir = 'assets/images/ranks/';
    $rank_images = [];

    if (files()->isDirectory($ranks_dir)) {
        $allowed_extensions = ['gif', 'png', 'jpg', 'jpeg', 'bmp', 'webp', 'avif', 'ico'];

        foreach (files()->files($ranks_dir) as $filePath) {
            $file = basename($filePath);
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (in_array($ext, $allowed_extensions, true)) {
                $rank_images[] = $file;
            }
        }
        sort($rank_images);
    }

    if ($mode == 'edit' || $mode == 'add') {
        //
        // They want to add a new rank, show the form.
        //
        $rank_id = request()->getInt('id');

        $s_hidden_fields = '';

        if ($mode == 'edit') {
            if (empty($rank_id)) {
                bb_die(__('MUST_SELECT_RANK'), 400);
            }

            $sql = 'SELECT * FROM ' . BB_RANKS . " WHERE rank_id = {$rank_id}";
            if (!$result = DB()->sql_query($sql)) {
                bb_die('Could not obtain ranks data #1');
            }

            $rank_info = DB()->sql_fetchrow($result);
            $s_hidden_fields .= '<input type="hidden" name="id" value="' . $rank_id . '" />';
        }

        $s_hidden_fields .= '<input type="hidden" name="mode" value="save" />';

        template()->assign_vars([
            'TPL_RANKS_EDIT' => true,

            'RANK' => !empty($rank_info['rank_title']) ? htmlCHR($rank_info['rank_title']) : '',
            'IMAGE' => !empty($rank_info['rank_image']) ? htmlCHR($rank_info['rank_image']) : 'assets/images/ranks/rank_image.png',
            'STYLE' => !empty($rank_info['rank_style']) ? htmlCHR($rank_info['rank_style']) : '',
            'IMAGE_DISPLAY' => !empty($rank_info['rank_image']) ? '<img src="/' . htmlCHR($rank_info['rank_image']) . '" />' : '',

            'S_RANK_ACTION' => 'admin_ranks.php',
            'S_HIDDEN_FIELDS' => $s_hidden_fields,
        ]);

        // Pass the list of images to the template
        foreach ($rank_images as $img) {
            $img_path = $ranks_dir . $img;
            $selected = !empty($rank_info['rank_image']) && $rank_info['rank_image'] == $img_path;

            template()->assign_block_vars('rank_images', [
                'IMAGE_FILE' => htmlCHR($img),
                'IMAGE_PATH' => htmlCHR($img_path),
                'SELECTED' => $selected,
            ]);
        }
    } elseif ($mode == 'save') {
        if (!request()->isPost()) {
            bb_die('CSRF token mismatch.', 419);
        }

        $rank_id = request()->post->getInt('id');
        $rank_title = trim(request()->post->getString('title'));
        $rank_style = trim(request()->post->getString('style'));
        $rank_image = trim(request()->post->getString('rank_image'));

        if ($rank_title == '') {
            bb_die(__('MUST_SELECT_RANK'), 400);
        }

        if ($rank_style !== '' && !preg_match('/^[A-Za-z0-9 _-]*$/', $rank_style)) {
            bb_die(__('WRONG_INPUT'), 400);
        }

        $allowed_rank_images = array_map(static fn (string $img): string => $ranks_dir . $img, $rank_images);
        if ($rank_image !== '' && !in_array($rank_image, $allowed_rank_images, true)) {
            $rank_image = '';
        }

        if ($rank_id) {
            $sql = 'UPDATE ' . BB_RANKS . "
				SET rank_title = '" . DB()->escape($rank_title) . "',
					rank_image = '" . DB()->escape($rank_image) . "',
					rank_style = '" . DB()->escape($rank_style) . "'
				WHERE rank_id = {$rank_id}";

            $message = __('RANK_UPDATED');
        } else {
            $sql = 'INSERT INTO ' . BB_RANKS . " (rank_title, rank_image, rank_style)
				VALUES ('" . DB()->escape($rank_title) . "', '" . DB()->escape($rank_image) . "', '" . DB()->escape($rank_style) . "')";

            $message = __('RANK_ADDED');
        }

        if (!$result = DB()->sql_query($sql)) {
            bb_die('Could not update / insert into ranks table');
        }

        $message .= '<br /><br />' . sprintf(__('CLICK_RETURN_RANKADMIN'), '<a href="admin_ranks.php">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>');

        datastore()->update('ranks');

        bb_die($message, 200);
    } elseif ($mode == 'delete') {
        //
        // Ok, they want to delete their rank
        //

        $confirmed = request()->isPost() && request()->post->has('confirm');
        $rank_id = $confirmed ? request()->post->getInt('id') : request()->getInt('id');

        if ($confirmed) {
            if ($rank_id) {
                $sql = 'DELETE FROM ' . BB_RANKS . " WHERE rank_id = {$rank_id}";

                if (!$result = DB()->sql_query($sql)) {
                    bb_die('Could not delete rank data');
                }

                $sql = 'UPDATE ' . BB_USERS . " SET user_rank = 0 WHERE user_rank = {$rank_id}";
                if (!$result = DB()->sql_query($sql)) {
                    bb_die(__('NO_UPDATE_RANKS'));
                }

                datastore()->update('ranks');

                bb_die(__('RANK_REMOVED') . '<br /><br />' . sprintf(__('CLICK_RETURN_RANKADMIN'), '<a href="admin_ranks.php">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>'), 200);
            } else {
                bb_die(__('MUST_SELECT_RANK'), 400);
            }
        } else {
            $hidden_fields = '<input type="hidden" name="mode" value="' . $mode . '" />';
            $hidden_fields .= '<input type="hidden" name="id" value="' . $rank_id . '" />';

            print_confirmation([
                'FORM_ACTION' => 'admin_ranks.php',
                'HIDDEN_FIELDS' => $hidden_fields,
            ]);
        }
    } else {
        bb_die('Invalid mode', 400);
    }
} else {
    //
    // Show the default page
    //
    $sql = 'SELECT * FROM ' . BB_RANKS . ' ORDER BY rank_title';
    if (!$result = DB()->sql_query($sql)) {
        bb_die('Could not obtain ranks data #2');
    }
    $rank_count = DB()->num_rows($result);
    $rank_rows = DB()->sql_fetchrowset($result);

    template()->assign_vars([
        'TPL_RANKS_LIST' => true,
        'S_RANKS_ACTION' => 'admin_ranks.php',
    ]);

    for ($i = 0; $i < $rank_count; $i++) {
        $rank = $rank_rows[$i]['rank_title'];
        $rank_id = $rank_rows[$i]['rank_id'];

        $row_class = !($i % 2) ? 'row1' : 'row2';

        template()->assign_block_vars('ranks', [
            'ROW_CLASS' => $row_class,
            'RANK' => htmlCHR($rank),
            'STYLE' => htmlCHR($rank_rows[$i]['rank_style']),
            'IMAGE_DISPLAY' => $rank_rows[$i]['rank_image'] ? '<img src="/' . htmlCHR($rank_rows[$i]['rank_image']) . '" />' : '',

            'U_RANK_EDIT' => "admin_ranks.php?mode=edit&amp;id={$rank_id}",
            'U_RANK_DELETE' => "admin_ranks.php?mode=delete&amp;id={$rank_id}",
        ]);
    }
}

print_page('admin_ranks.tpl', 'admin');

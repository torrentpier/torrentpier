<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!empty($setmodules)) {
    $module['GENERAL']['WORD_CENSOR'] = basename(__FILE__);

    return;
}

if (!config()->get('forum.use_word_censor')) {
    bb_die('Word censor disabled <br /><br /> (use_word_censor in config/forum.php)', 403);
}

$mode = htmlspecialchars(request()->getString('mode'));

if (request()->has('add')) {
    $mode = 'add';
} elseif (request()->isPost() && request()->post->has('save')) {
    $mode = 'save';
}

if ($mode != '') {
    if ($mode == 'edit' || $mode == 'add') {
        $word_id = request()->getInt('id');

        $s_hidden_fields = $word = $replacement = '';

        if ($mode == 'edit') {
            if ($word_id) {
                $sql = 'SELECT * FROM ' . BB_WORDS . " WHERE word_id = {$word_id}";
                if (!$result = DB()->sql_query($sql)) {
                    bb_die('Could not query words table #1');
                }

                $word_info = DB()->sql_fetchrow($result);
                if (!$word_info) {
                    bb_die(__('NO_WORD_SELECTED'), 404);
                }
                $s_hidden_fields .= '<input type="hidden" name="id" value="' . $word_id . '" />';
                $word = $word_info['word'];
                $replacement = $word_info['replacement'];
            } else {
                bb_die(__('NO_WORD_SELECTED'), 400);
            }
        }

        template()->assign_vars([
            'TPL_ADMIN_WORDS_EDIT' => true,
            'WORD' => htmlspecialchars($word, ENT_QUOTES),
            'REPLACEMENT' => htmlspecialchars($replacement, ENT_QUOTES),
            'S_WORDS_ACTION' => 'admin_words.php',
            'S_HIDDEN_FIELDS' => $s_hidden_fields,
        ]);
    } elseif ($mode == 'save' && request()->isPost()) {
        $word_id = request()->post->getInt('id');
        $word = trim(request()->post->getString('word'));
        $replacement = trim(request()->post->getString('replacement'));

        if ($word == '' || $replacement == '') {
            bb_die(__('MUST_ENTER_WORD'), 400);
        }

        if ($word_id) {
            $sql = 'UPDATE ' . BB_WORDS . "
				SET word = '" . DB()->escape($word) . "', replacement = '" . DB()->escape($replacement) . "'
				WHERE word_id = {$word_id}";
            $message = __('WORD_UPDATED');
        } else {
            $sql = 'INSERT INTO ' . BB_WORDS . " (word, replacement)
				VALUES ('" . DB()->escape($word) . "', '" . DB()->escape($replacement) . "')";
            $message = __('WORD_ADDED');
        }

        if (!$result = DB()->sql_query($sql)) {
            bb_die('Could not insert data into words table');
        }

        datastore()->update('censor');
        censor()->reload(); // Reload the singleton instance with updated words
        $message .= '<br /><br />' . sprintf(__('CLICK_RETURN_WORDADMIN'), '<a href="admin_words.php">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>');

        bb_die($message, 200);
    } elseif ($mode == 'delete') {
        $word_id = request()->getInt('id');

        if (!$word_id) {
            bb_die(__('NO_WORD_SELECTED'), 400);
        }

        if (request()->isPost() && request()->post->has('confirm')) {
            $word_id = request()->post->getInt('id');
            $sql = 'DELETE FROM ' . BB_WORDS . " WHERE word_id = {$word_id}";

            if (!$result = DB()->sql_query($sql)) {
                bb_die('Could not remove data from words table');
            }

            if (DB()->affected_rows() < 1) {
                bb_die(__('NO_WORD_SELECTED'), 404);
            }

            datastore()->update('censor');
            censor()->reload(); // Reload the singleton instance with updated words

            bb_die(__('WORD_REMOVED') . '<br /><br />' . sprintf(__('CLICK_RETURN_WORDADMIN'), '<a href="admin_words.php">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>'), 200);
        }

        $hidden_fields = '<input type="hidden" name="mode" value="delete" />';
        $hidden_fields .= '<input type="hidden" name="id" value="' . $word_id . '" />';

        print_confirmation([
            'FORM_ACTION' => 'admin_words.php',
            'HIDDEN_FIELDS' => $hidden_fields,
        ]);
    }
} else {
    $sql = 'SELECT * FROM ' . BB_WORDS . ' ORDER BY word';
    if (!$result = DB()->sql_query($sql)) {
        bb_die('Could not query words table #2');
    }

    $word_rows = DB()->sql_fetchrowset($result);
    $word_count = count($word_rows);

    template()->assign_vars([
        'TPL_ADMIN_WORDS_LIST' => true,
        'S_WORDS_ACTION' => 'admin_words.php',
        'S_HIDDEN_FIELDS' => '',
    ]);

    for ($i = 0; $i < $word_count; $i++) {
        $word = $word_rows[$i]['word'];
        $replacement = $word_rows[$i]['replacement'];
        $word_id = $word_rows[$i]['word_id'];

        $row_class = !($i % 2) ? 'row1' : 'row2';

        template()->assign_block_vars('words', [
            'ROW_CLASS' => $row_class,
            'WORD' => htmlspecialchars($word, ENT_QUOTES),
            'REPLACEMENT' => htmlspecialchars($replacement, ENT_QUOTES),
            'U_WORD_EDIT' => "admin_words.php?mode=edit&amp;id={$word_id}",
            'U_WORD_DELETE' => "admin_words.php?mode=delete&amp;id={$word_id}",
        ]);
    }
}

print_page('admin_words.tpl', 'admin');

<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

// Is send through board enabled? No, return to index
if (!config()->get('mail.board_email_form')) {
    redirect('/');
}

set_die_append_msg();

if (!config()->get('mail.enabled')) {
    bb_die(__('EMAILER_DISABLED'));
}

if (request()->query->has(POST_USERS_URL) || request()->post->has(POST_USERS_URL)) {
    $user_id = request()->query->has(POST_USERS_URL) ? request()->query->getInt(POST_USERS_URL) : request()->post->getInt(POST_USERS_URL);
} else {
    bb_die(__('NO_USER_SPECIFIED'));
}

if ($user_id <= 0) {
    bb_die(__('NO_USER_SPECIFIED'));
}

if (IS_GUEST) {
    redirect(LOGIN_URL . '?redirect=' . url()->memberEmail($user_id));
}

$errors = [];

$sql = 'SELECT username, user_id, user_rank, user_email, user_lang, user_active, user_opt
	FROM ' . BB_USERS . "
	WHERE user_id = {$user_id}
";

if ($row = DB()->fetch_row($sql)) {
    if (!$row['user_active'] && !IS_ADMIN) {
        bb_die(__('USER_NOT_EXIST'));
    }

    if (!IS_ADMIN && !bf($row['user_opt'], 'user_opt', 'user_viewemail')) {
        bb_die(__('NOT_AUTHORISED'), 403);
    }

    $username = $row['username'];
    $user_email = $row['user_email'];
    $user_lang = $row['user_lang'];

    if (request()->post->has('submit')) {
        $floodKey = 'email_flood_' . (int)userdata('user_id');
        $floodInterval = max((int)config()->get('flood_interval'), 60);
        if (!IS_AM && CACHE('bb_cache')->get($floodKey)) {
            bb_die(__('FLOOD_ERROR'), 429);
        }

        $subject = trim(html_entity_decode((string)request()->post->get('subject', '')));
        $message = trim(html_entity_decode((string)request()->post->get('message', '')));

        if (!$subject) {
            $errors[] = __('EMPTY_SUBJECT_EMAIL');
        }
        if (!$message) {
            $errors[] = __('EMPTY_MESSAGE_EMAIL');
        }

        if (!$errors) {
            // Sending email
            $emailer = new TorrentPier\Emailer;

            $emailer->set_to($user_email, $username);
            $emailer->set_subject($subject);

            $emailer->set_template('profile_send_email', $user_lang);
            $emailer->assign_vars([
                'FROM_USERNAME' => userdata('username'),
                'TO_USERNAME' => $username,
                'MESSAGE' => $message,
            ]);

            if ($emailer->send()) {
                if (!IS_AM) {
                    CACHE('bb_cache')->set($floodKey, TIMENOW, $floodInterval);
                }
                bb_die(__('EMAIL_SENT'));
            }

            bb_die(__('EMAILER_DISABLED'), 500);
        }
    }

    print_page('usercp_email.twig', variables: [
        'USERNAME' => profile_url($row),
        'S_HIDDEN_FIELDS' => '',
        'S_POST_ACTION' => url()->memberEmail($user_id, $username),
        'ERROR_MESSAGE' => ($errors) ? implode('<br />', array_unique($errors)) : '',
    ]);
} else {
    bb_die(__('USER_NOT_EXIST'));
}

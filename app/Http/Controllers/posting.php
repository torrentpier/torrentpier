<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

/*
 * ===========================================================================
 * Refactor to Modern Controller
 * ===========================================================================
 * Target: Convert to PSR-7 controller with constructor dependency injection
 *
 * Dependencies to inject:
 * - TorrentPier\Config (configuration access)
 * - TorrentPier\Database\Database (database operations)
 * - TorrentPier\Legacy\User (user session and permissions)
 * - TorrentPier\Http\Request (HTTP request handling)
 * - TorrentPier\Legacy\Templates (template rendering)
 * - TorrentPier\Legacy\Language (translations)
 * - TorrentPier\Legacy\BBCode (BBCode parsing)
 *
 * Target namespace: TorrentPier\Http\Controllers
 * Target class: PostingController
 *
 * Key refactoring tasks:
 * 1. Extract procedural code into controller methods
 * 2. Replace global function calls with injected dependencies
 * 3. Implement PSR-7 request/response handling
 * 4. Add proper validation using dedicated validator classes
 * 5. Extract business logic into PostService
 * 6. Add proper error handling with exceptions
 * ===========================================================================
 */

page_cfg('load_tpl_vars', [
    'post_icons',
]);
page_cfg('allow_robots', false);

$submit = (bool)request()->get('post');
$refresh = $preview = (bool)request()->get('preview');
$delete = (bool)request()->get('delete');
$mode = (string)request()->get('mode');
$del_attachment = request()->post->has('del_attachment');
$confirm = request()->post->has('confirm');

$forum_id = request()->getInt(POST_FORUM_URL);
$topic_id = request()->getInt(POST_TOPIC_URL);
$post_id = request()->getInt(POST_POST_URL);

// Set topic type
$topic_type = request()->post->has('topictype') ? request()->post->getInt('topictype') : POST_NORMAL;
$topic_type = in_array($topic_type, [POST_NORMAL, POST_STICKY, POST_ANNOUNCE]) ? $topic_type : POST_NORMAL;

$selected_rg = 0;
$switch_rg_sig = 0;
$switch_poster_rg_sig = 0;
$anonymous_mode = 0;

if ($mode == 'smilies') {
    generate_smilies('window');
    exit;
}

set_die_append_msg($forum_id, $topic_id);

// What auth type do we need to check?
$is_auth = [];
switch ($mode) {
    case 'newtopic':
    case 'new_rel':
        if (bf(userdata('user_opt'), 'user_opt', 'dis_topic')) {
            bb_die(__('RULES_POST_CANNOT'), 403);
        }
        if ($topic_type == POST_ANNOUNCE) {
            $is_auth_type = 'auth_announce';
        } elseif ($topic_type == POST_STICKY) {
            $is_auth_type = 'auth_sticky';
        } else {
            $is_auth_type = 'auth_post';
        }
        break;

    case 'reply':
    case 'quote':
        if (bf(userdata('user_opt'), 'user_opt', 'dis_post')) {
            bb_die(__('RULES_REPLY_CANNOT'), 403);
        }
        $is_auth_type = 'auth_reply';
        break;

    case 'editpost':
        if (bf(userdata('user_opt'), 'user_opt', 'dis_post_edit')) {
            bb_die(__('RULES_EDIT_CANNOT'), 403);
        }
        $is_auth_type = 'auth_edit';
        break;

    case 'delete':
        $is_auth_type = 'auth_delete';
        break;

    default:
        bb_simple_die(__('NO_POST_MODE'));
        break;
}

// Various lookups to find topic_id, forum_id, post_id etc
$error_msg = '';
$post_data = [];
switch ($mode) {
    case 'newtopic':
    case 'new_rel':
        if (!$forum_id) {
            bb_simple_die(__('FORUM_NOT_EXIST'));
        }
        $sql = 'SELECT * FROM ' . BB_FORUMS . " WHERE forum_id = {$forum_id} LIMIT 1";
        break;

    case 'reply':
        if (!$topic_id) {
            bb_die(__('NO_TOPIC_ID'), 400);
        }
        $sql = 'SELECT f.*, t.*
			FROM ' . BB_FORUMS . ' f, ' . BB_TOPICS . " t
			WHERE t.topic_id = {$topic_id}
				AND f.forum_id = t.forum_id
			LIMIT 1";
        break;

    case 'quote':
    case 'editpost':
    case 'delete':
        if (!$post_id) {
            bb_simple_die(__('NO_POST_ID'));
        }

        $select_sql = 'SELECT f.*, t.*, p.*';
        $select_sql .= !$submit ? ', pt.*, u.username, u.user_id' : '';

        $from_sql = 'FROM ' . BB_POSTS . ' p, ' . BB_TOPICS . ' t, ' . BB_FORUMS . ' f';
        $from_sql .= !$submit ? ', ' . BB_POSTS_TEXT . ' pt, ' . BB_USERS . ' u' : '';

        $where_sql = "
			WHERE p.post_id = {$post_id}
			AND t.topic_id = p.topic_id
			AND f.forum_id = p.forum_id
		";
        $where_sql .= (!$submit) ? '
			AND pt.post_id = p.post_id
			AND u.user_id = p.poster_id
		' : '';

        $sql = "{$select_sql} {$from_sql} {$where_sql} LIMIT 1";
        break;

    default:
        bb_simple_die(__('NO_VALID_MODE'));
}

if ($post_info = DB()->fetch_row($sql)) {
    $forum_id = $post_info['forum_id'];
    $forum_name = $post_info['forum_name'];

    set_die_append_msg($forum_id);

    $is_auth = auth(AUTH_ALL, $forum_id, userdata(), $post_info);

    if ($post_info['forum_status'] == FORUM_LOCKED && !$is_auth['auth_mod']) {
        bb_die(__('FORUM_LOCKED'), 403);
    } elseif ($mode != 'newtopic' && $mode != 'new_rel' && $post_info['topic_status'] == TOPIC_LOCKED && !$is_auth['auth_mod']) {
        bb_die(__('TOPIC_LOCKED'), 403);
    }

    if ($mode == 'editpost' || $mode == 'delete') {
        $topic_id = $post_info['topic_id'];

        $post_data['poster_post'] = ($post_info['poster_id'] == userdata('user_id'));
        $post_data['first_post'] = ($post_info['topic_first_post_id'] == $post_id);
        $post_data['last_post'] = ($post_info['topic_last_post_id'] == $post_id);
        $post_data['last_topic'] = ($post_info['forum_last_post_id'] == $post_id);
        $post_data['topic_type'] = $post_info['topic_type'];
        $post_data['poster_id'] = $post_info['poster_id'];

        $selected_rg = $post_info['poster_rg_id'];
        $switch_rg_sig = (bool)$post_info['attach_rg_sig'];

        // Can this user edit/delete the post?
        if ($post_info['poster_id'] != userdata('user_id') && !$is_auth['auth_mod']) {
            $auth_err = ($delete || $mode == 'delete') ? __('DELETE_OWN_POSTS') : __('EDIT_OWN_POSTS');
        } elseif (!$post_data['last_post'] && !$is_auth['auth_mod'] && ($mode == 'delete' || $delete)) {
            $auth_err = __('CANNOT_DELETE_REPLIED');
        }

        if (isset($auth_err)) {
            bb_die($auth_err);
        }
    } else {
        if ($mode == 'quote') {
            $topic_id = $post_info['topic_id'];
        }
        if ($mode == 'newtopic') {
            $post_data['topic_type'] = POST_NORMAL;
        }
        $post_data['first_post'] = ($mode == 'newtopic');
        $post_data['last_post'] = false;
    }
} else {
    $missingKey = ($mode === 'newtopic' || $mode === 'new_rel') ? 'FORUM_NOT_EXIST' : 'NO_SUCH_POST';
    bb_die(__($missingKey), 404);
}

// The user is not authed, if they're not logged in then redirect
// them, else show them an error message
if (!$is_auth[$is_auth_type]) {
    if (!IS_GUEST) {
        bb_die(sprintf(__('SORRY_' . strtoupper($is_auth_type)), $is_auth[$is_auth_type . '_type']));
    }

    switch ($mode) {
        case 'newtopic':
            $redirect = 'mode=newtopic&' . POST_FORUM_URL . "={$forum_id}";
            break;
        case 'new_rel':
            $redirect = 'mode=new_rel&' . POST_FORUM_URL . "={$forum_id}";
            break;
        case 'reply':
            $redirect = 'mode=reply&' . POST_TOPIC_URL . "={$topic_id}";
            break;
        case 'quote':
        case 'editpost':
            $redirect = 'mode=quote&' . POST_POST_URL . "={$post_id}";
            break;
        default:
            $redirect = '';
    }
    redirect(LOGIN_URL . '?redirect=/' . POSTING_URL . "?{$redirect}");
}

// Anonymous posting support
// OR logic is intentional: anonymous posting is enabled if EITHER the global setting is on
// OR the per-forum setting is on. This lets admins enable it globally for all forums,
// or selectively per-forum when the global setting is off.
$forum_allows_anonymous = !empty($post_info['allow_anonymous']) || config()->get('forum.allow_anonymous_posting');
if ($forum_allows_anonymous && !IS_GUEST) {
    // On edit, use the post's current anonymous state; otherwise use user's default preference.
    // Retroactive toggle on edit is intentional — users should be able to anonymize/deanonymize their posts.
    $anonymous_mode = ($mode == 'editpost' && isset($post_info['post_anonymous']))
        ? (int)$post_info['post_anonymous']
        : (int)bf(userdata('user_opt'), 'user_opt', 'user_anonymous');
}

if ($mode == 'new_rel') {
    if ($tor_status = implode(',', config()->get('tracker.tor_cannot_new'))) {
        $sql = DB()->fetch_rowset('SELECT t.topic_title, t.topic_id, tor.tor_status
			FROM ' . BB_BT_TORRENTS . ' tor, ' . BB_TOPICS . ' t
			WHERE poster_id = ' . userdata('user_id') . "
				AND tor.topic_id = t.topic_id
				AND tor.tor_status IN ({$tor_status})
			ORDER BY tor.reg_time
		");

        $topics = '';
        foreach ($sql as $row) {
            $topics .= config()->get('tracker.tor_icons')[$row['tor_status']] . '<a href="' . TOPIC_URL . $row['topic_id'] . '">' . $row['topic_title'] . '</a><div class="spacer_12"></div>';
        }
        if ($topics && !(IS_SUPER_ADMIN && request()->query->has('edit_tpl'))) {
            bb_die($topics . __('UNEXECUTED_RELEASE'));
        }
    }
    require INC_DIR . '/posting_tpl.php';
    exit;
}

// Disallowed release editing with a certain status
if (!empty(config()->get('tracker.tor_cannot_edit')) && $post_info['allow_reg_tracker'] && $post_data['first_post'] && !IS_AM) {
    if ($tor_status = DB()->fetch_row('SELECT tor_status FROM ' . BB_BT_TORRENTS . " WHERE topic_id = {$topic_id} AND forum_id = {$forum_id} AND tor_status IN(" . implode(',', config()->get('tracker.tor_cannot_edit')) . ') LIMIT 1')) {
        bb_die(__('NOT_EDIT_TOR_STATUS') . ':&nbsp;<span title="' . __('TOR_STATUS_NAME')[$tor_status['tor_status']] . '">' . config()->get('tracker.tor_icons')[$tor_status['tor_status']] . '&nbsp;' . __('TOR_STATUS_NAME')[$tor_status['tor_status']] . '</span>.');
    }
}

// Handle attachment deletion
if ($del_attachment && $mode == 'editpost' && $post_data['first_post']) {
    $can_delete = $post_data['poster_post'] || $is_auth['auth_mod'];

    if ($can_delete && $post_info['attach_ext_id']) {
        TorrentPier\Attachment::delete($topic_id);

        // Refresh post_info
        $post_info['attach_ext_id'] = 0;
        $post_info['tracker_status'] = 0;
    }

    $refresh = true;
}

// Notify & Allow robots indexing
$robots_indexing = $post_info['topic_allow_robots'] ?? true;
if ($submit || $refresh) {
    if ($is_auth['auth_mod']) {
        if ($post_info['auth_read'] == AUTH_ALL) {
            $robots_indexing = request()->post->has('robots');
        } else {
            $robots_indexing = true;
        }
    }
    $notify_user = (int)request()->post->has('notify');

    // Read anonymous posting checkbox
    if (!IS_GUEST && $forum_allows_anonymous) {
        $anonymous_mode = (int)request()->post->has('anonymous');
    }
} else {
    $notify_user = bf(userdata('user_opt'), 'user_opt', 'user_notify');

    if (!IS_GUEST && $mode != 'newtopic' && !$notify_user) {
        $notify_user = (int)DB()->fetch_row('SELECT topic_id FROM ' . BB_TOPICS_WATCH . " WHERE topic_id = {$topic_id} AND user_id = " . userdata('user_id'));
    }
}

$update_post_time = request()->post->has('update_post_time');

// If while you were writing a response, new messages appeared in the topic,
// before your message is sent, a warning is displayed with an overview of these messages
$topic_has_new_posts = false;

if (!IS_GUEST && $mode != 'newtopic' && ($submit || $preview || $mode == 'quote' || $mode == 'reply') && request()->cookies->has(COOKIE_TOPIC)) {
    if ($topic_last_read = max((int)(tracking_topics()[$topic_id] ?? 0), (int)(tracking_forums()[$forum_id] ?? 0))) {
        $sql = 'SELECT p.*, pt.post_text, u.username, u.user_rank
			FROM ' . BB_POSTS . ' p, ' . BB_POSTS_TEXT . ' pt, ' . BB_USERS . ' u
			WHERE p.topic_id = ' . (int)$topic_id . "
				AND u.user_id = p.poster_id
				AND pt.post_id = p.post_id
				AND p.post_time > {$topic_last_read}
			ORDER BY p.post_time
			LIMIT " . config()->get('posts_per_page');

        if ($rowset = DB()->fetch_rowset($sql)) {
            $topic_has_new_posts = true;

            $newPosts = [];
            foreach ($rowset as $i => $row) {
                $anon_post = !empty($row['post_anonymous']) && !IS_AM;
                $newPosts[] = [
                    'ROW_CLASS' => !($i % 2) ? 'row1' : 'row2',
                    'POSTER' => $anon_post ? htmlCHR(__('ANONYMOUS')) : profile_url($row),
                    'POSTER_NAME_JS' => $anon_post ? addslashes(__('ANONYMOUS')) : addslashes($row['username']),
                    'POST_DATE' => '<a class="small" href="' . POST_URL . $row['post_id'] . '#' . $row['post_id'] . '" title="' . __('POST_LINK') . '">' . bb_date($row['post_time'], config()->get('localization.date_formats.post')) . '</a>',
                    'MESSAGE' => bbcode()->getParsedPost($row),
                ];
            }
            template()->assign_vars([
                'TPL_SHOW_NEW_POSTS' => true,
                'NEW_POSTS' => $newPosts,
            ]);

            $topics_tracking = &tracking_topics();
            set_tracks(COOKIE_TOPIC, $topics_tracking, $topic_id);
            unset($rowset);
        }
    }
}

// Confirm deletion
if (($delete || $mode == 'delete') && !$confirm) {
    if (request()->post->has('cancel')) {
        redirect(POST_URL . "{$post_id}#{$post_id}");
    }
    $hidden_fields = [
        POST_POST_URL => $post_id,
        'mode' => 'delete',
    ];
    print_confirmation([
        'QUESTION' => __('CONFIRM_DELETE'),
        'FORM_ACTION' => POSTING_URL,
        'HIDDEN_FIELDS' => build_hidden_fields($hidden_fields),
    ]);
} elseif (($submit || $confirm) && !$topic_has_new_posts) {
    //
    // Submit post (newtopic, edit, reply, etc.)
    //
    $return_message = '';
    $return_meta = '';

    switch ($mode) {
        case 'editpost':
        case 'newtopic':
        case 'reply':
            $username = request()->post->has('username') ? clean_username(request()->post->get('username')) : '';
            $subject = request()->post->has('subject') ? clean_title(request()->post->get('subject')) : '';
            $message = request()->post->has('message') ? bbcode()->prepareMessage(request()->post->get('message')) : '';
            $poster_rg_raw = request()->post->getInt('poster_rg', -1);
            $poster_rg_id = ($poster_rg_raw > 0) ? $poster_rg_raw : 0;
            if ($poster_rg_id > 0) {
                $rgOwnerId = ($mode === 'editpost' && $is_auth['auth_mod'] && !empty($post_info['poster_id']))
                    ? (int)$post_info['poster_id']
                    : (int)userdata('user_id');
                $rgValid = DB()->fetch_row('
                    SELECT g.group_id
                    FROM ' . BB_GROUPS . ' g
                    LEFT JOIN ' . BB_USER_GROUP . " ug ON (ug.group_id = g.group_id AND ug.user_id = {$rgOwnerId} AND ug.user_pending = 0)
                    WHERE g.group_id = {$poster_rg_id}
                        AND g.release_group = 1
                        AND (ug.user_id IS NOT NULL OR g.group_moderator = {$rgOwnerId})
                    LIMIT 1
                ");
                if (!$rgValid) {
                    $poster_rg_id = 0;
                }
            }
            $attach_rg_sig = (request()->post->has('attach_rg_sig') && $poster_rg_id > 0) ? 1 : 0;

            TorrentPier\Legacy\Post::prepare_post($mode, $post_data, $error_msg, $username, $subject, $message);

            if (!$error_msg) {
                $fallback_type = $post_data['topic_type'] ?? POST_NORMAL;
                if ($topic_type == POST_STICKY && !$is_auth['auth_sticky']) {
                    $topic_type = $fallback_type;
                } elseif ($topic_type == POST_ANNOUNCE && !$is_auth['auth_announce']) {
                    $topic_type = $fallback_type;
                }

                TorrentPier\Legacy\Post::submit_post($mode, $post_data, $return_message, $return_meta, $forum_id, $topic_id, $post_id, $topic_type, DB()->escape($username), DB()->escape($subject), DB()->escape($message), $update_post_time, $poster_rg_id, $attach_rg_sig, (int)$robots_indexing, (bool)$post_info['allow_reg_tracker'], (bool)$is_auth['auth_mod'], (int)$anonymous_mode);

                $post_url = POST_URL . "{$post_id}#{$post_id}";
                $post_msg = ($mode == 'editpost') ? __('EDITED') : __('STORED');
                $onclick = ($mode == 'editpost') ? 'onclick="return post2url(this.href);"' : '';
                $return_message .= $post_msg . '<br /><br />
					<a ' . $onclick . ' href="' . $post_url . '" >' . __('POST_RETURN') . '</a>
				';
            }
            break;

        case 'delete':
            if (!$post_data['first_post']) {
                TorrentPier\Legacy\Post::delete_post($mode, $post_data, $return_message, $return_meta, $forum_id, $topic_id, $post_id);
            } else {
                redirect('modcp?' . POST_TOPIC_URL . "={$topic_id}&mode=delete&sid=" . userdata('session_id'));
            }
            break;
    }

    if (!$error_msg) {
        if (!in_array($mode, ['editpost', 'delete'])) {
            $user_id = ($mode == 'reply' || $mode == 'newtopic') ? userdata('user_id') : $post_data['poster_id'];
            TorrentPier\Legacy\Post::update_post_stats($mode, $post_data, $forum_id, $topic_id, $post_id, $user_id);
        }
        // Handle file upload for the first post in tracker forums
        $is_first_post = $mode == 'newtopic' || ($mode == 'editpost' && $post_data['first_post']);
        $can_upload = $post_info['allow_reg_tracker'] && $is_auth['auth_attachments'] && $is_first_post;
        $file_attached = !empty($post_info['attach_ext_id']);
        $fileData = request()->getFileAsArray('fileupload');
        $has_file = $fileData && $fileData['error'] === UPLOAD_ERR_OK;

        if ($can_upload && $has_file && (!$file_attached || $mode == 'editpost')) {
            $result = TorrentPier\Attachment::store(
                $topic_id,
                $fileData,
                !empty($post_info['tracker_status']),
            );
            if (!$result['success']) {
                $error_msg = $result['error'];
            }
        }

        if (!$error_msg) {
            TorrentPier\Legacy\Post::user_notification($mode, $post_data, $post_info['topic_title'], $forum_id, $topic_id, $notify_user);
        }

        if ($mode == 'newtopic' || $mode == 'reply') {
            $topics_tracking = &tracking_topics();
            set_tracks(COOKIE_TOPIC, $topics_tracking, $topic_id);
        }

        // Auto-register torrent on tracker
        if (TorrentPier\Attachment::exists($topic_id) && !$error_msg) {
            TorrentPier\Torrent\Registry::returnMessage($return_message);
            TorrentPier\Torrent\Registry::autoRegister(
                $topic_id,
                userdata('user_id'),
                $forum_id,
                $post_info['forum_parent'] ?? null,
            );
        }

        if ($mode == 'reply' && $post_info['topic_status'] == TOPIC_LOCKED) {
            $locked_warn = '
				<div class="warnColor1">
					<b>' . __('LOCKED_WARN') . '</b>
				</div>
				<br /><hr/><br />
			';
            $return_message = $locked_warn . $return_message;
        }

        bb_die($return_message);
    }
}

if ($refresh || $error_msg || ($submit && $topic_has_new_posts)) {
    $username = request()->post->has('username') ? clean_username(request()->post->get('username')) : '';
    $subject = request()->post->has('subject') ? clean_title(request()->post->get('subject')) : '';
    $message = request()->post->has('message') ? bbcode()->prepareMessage(request()->post->get('message')) : '';

    if ($preview) {
        $preview_subject = $subject;
        $preview_username = $username;
        $preview_message = htmlCHR($message, false, ENT_NOQUOTES);
        $preview_message = bbcode()->toHtml($preview_message);

        template()->assign_vars([
            'TPL_PREVIEW_POST' => true,
            'TOPIC_TITLE' => $preview_subject,
            'POST_SUBJECT' => $preview_subject,
            'POSTER_NAME' => $preview_username,
            'POST_DATE' => bb_date(TIMENOW),
            'PREVIEW_MSG' => $preview_message,
        ]);
    }
} else {
    // User default entry point
    if ($mode == 'newtopic') {
        $username = !IS_GUEST ? userdata('username') : '';
        $subject = $message = '';
    } elseif ($mode == 'reply') {
        $username = !IS_GUEST ? userdata('username') : '';
        $subject = $message = '';
    } elseif ($mode == 'quote' || $mode == 'editpost') {
        $subject = ($post_data['first_post']) ? $post_info['topic_title'] : '';
        $message = $post_info['post_text'];

        if ($mode == 'quote') {
            if ($post_info['attach_ext_id'] == TORRENT_EXT_ID && !IS_AM) {
                $message = $post_info['topic_title'];
            }
            $quote_username = ($post_info['post_username'] != '') ? $post_info['post_username'] : $post_info['username'];
            if (!empty($post_info['post_anonymous'])) {
                $quote_username = __('ANONYMOUS');
            }
            $message = '[quote="' . $quote_username . '"][qpost=' . $post_info['post_id'] . ']' . $message . '[/quote]';

            // hide user passkey
            $message = preg_replace('#(?<=[\?&;]' . config()->get('tracker.passkey_key') . '=)[a-zA-Z0-9]#', 'passkey', $message);
            // hide sid
            $message = preg_replace('#(?<=[\?&;]sid=)[a-zA-Z0-9]#', 'sid', $message);

            $subject = censor()->censorString($subject);
            $message = censor()->censorString($message);

            if (!preg_match('/^Re:/', $subject) && !empty($subject)) {
                $subject = 'Re: ' . $subject;
            }

            $mode = 'reply';
        } else {
            $username = ($post_info['user_id'] == GUEST_UID && !empty($post_info['post_username'])) ? $post_info['post_username'] : '';
        }
    }
}

if ($error_msg) {
    template()->assign_vars(['ERROR_MESSAGE' => $error_msg]);
}

if (IS_GUEST || ($mode == 'editpost' && $post_info['poster_id'] == GUEST_UID)) {
    template()->assign_var('POSTING_USERNAME');
}

// Notify checkbox
if (!IS_GUEST) {
    if ($mode != 'editpost' || ($mode == 'editpost' && $post_info['poster_id'] != GUEST_UID)) {
        template()->assign_var('SHOW_NOTIFY_CHECKBOX');
    }
}

$topic_type_toggle = '';
if ($mode == 'newtopic' || ($mode == 'editpost' && $post_data['first_post'])) {
    // Allow robots indexing
    if ($is_auth['auth_mod'] && $post_info['auth_read'] == AUTH_ALL) {
        template()->assign_var('SHOW_ROBOTS_CHECKBOX');
    }

    if ($is_auth['auth_sticky']) {
        $topic_type_toggle .= '<label><input type="radio" name="topictype" value="' . POST_STICKY . '"';
        if (isset($post_data['topic_type']) && ($post_data['topic_type'] == POST_STICKY || $topic_type == POST_STICKY)) {
            $topic_type_toggle .= ' checked';
        }
        $topic_type_toggle .= ' /> ' . __('POST_STICKY') . '</label>&nbsp;&nbsp;';
    }

    if ($is_auth['auth_announce']) {
        $topic_type_toggle .= '<label><input type="radio" name="topictype" value="' . POST_ANNOUNCE . '"';
        if (isset($post_data['topic_type']) && ($post_data['topic_type'] == POST_ANNOUNCE || $topic_type == POST_ANNOUNCE)) {
            $topic_type_toggle .= ' checked';
        }
        $topic_type_toggle .= ' /> ' . __('POST_ANNOUNCEMENT') . '</label>&nbsp;&nbsp;';
    }

    if ($topic_type_toggle != '') {
        $topic_type_toggle = __('POST_TOPIC_AS') . ': <label><input type="radio" name="topictype" value="' . POST_NORMAL . '"' . ((!isset($post_data['topic_type']) || $post_data['topic_type'] == POST_NORMAL || $topic_type == POST_NORMAL) ? ' checked' : '') . ' /> ' . __('POST_NORMAL') . '</label>&nbsp;&nbsp;' . $topic_type_toggle;
    }
}
//bt
$topic_dl_type = $post_info['topic_dl_type'] ?? 0;

if ($post_info['allow_reg_tracker'] && $post_data['first_post'] && ($topic_dl_type || $is_auth['auth_mod'])) {
    if (!empty($post_info['tracker_status'])) {
        if (!$topic_type_toggle) {
            $topic_type_toggle = __('POST_TOPIC_AS') . ': ';
        }

        $dl_ds = $dl_ch = $dl_hid = '';
        $dl_type_name = 'topic_dl_type';
        $dl_type_val = $topic_dl_type ? 1 : 0;

        if (!$post_info['allow_reg_tracker'] && !$is_auth['auth_mod']) {
            $dl_ds = ' disabled ';
            $dl_hid = '<input type="hidden" name="topic_dl_type" value="' . $dl_type_val . '" />';
            $dl_type_name = '';
        }

        $dl_ch = ($mode == 'editpost' && $post_data['first_post'] && $topic_dl_type) ? ' checked ' : '';

        $topic_type_toggle .= '<nobr><input type="checkbox" name="' . $dl_type_name . '" id="topic_dl_type_id" ' . $dl_ds . $dl_ch . ' /><label for="topic_dl_type_id"> ' . __('POST_DOWNLOAD') . '</label></nobr>';
        $topic_type_toggle .= $dl_hid;
    }
}
//bt end

// Get poster release group data
if (userdata('user_level') == GROUP_MEMBER || IS_AM) {
    $poster_rgroups = '';

    $sql = 'SELECT ug.group_id, g.group_name, g.release_group
		FROM ' . BB_USER_GROUP . ' ug
		INNER JOIN ' . BB_GROUPS . ' g ON(g.group_id = ug.group_id)
		WHERE ug.user_id = ' . userdata('user_id') . '
			AND g.release_group = 1
		ORDER BY g.group_name';

    foreach (DB()->fetch_rowset($sql) as $row) {
        $selected_opt = ($row['group_id'] == $selected_rg) ? 'selected' : '';
        $poster_rgroups .= '<option value="' . $row['group_id'] . '" ' . $selected_opt . '>' . $row['group_name'] . '</option>';
    }
}

// Assign posting title & hidden fields
$page_title = '';
$hidden_form_fields = '<input type="hidden" name="mode" value="' . $mode . '" />';

switch ($mode) {
    case 'newtopic':
        $page_title = __('POST_A_NEW_TOPIC');
        $hidden_form_fields .= '<input type="hidden" name="' . POST_FORUM_URL . '" value="' . $forum_id . '" />';
        break;

    case 'reply':
        $page_title = __('POST_A_REPLY');
        $hidden_form_fields .= '<input type="hidden" name="' . POST_TOPIC_URL . '" value="' . $topic_id . '" />';
        break;

    case 'editpost':
        $page_title = __('EDIT_POST');
        $hidden_form_fields .= '<input type="hidden" name="' . POST_POST_URL . '" value="' . $post_id . '" />';
        break;
}

// Generate smilies listing for page output
generate_smilies('inline');

template()->set_filenames(['body' => 'posting.twig']);

// Output the data to the template
template()->assign_vars([
    'FORUM_NAME' => htmlCHR($forum_name),
    'PAGE_TITLE' => $page_title,
    'POSTING_TYPE_TITLE' => $page_title,
    'POSTING_TOPIC_URL' => ($mode != 'newtopic') ? url()->topic($topic_id, $post_info['topic_title']) : '',
    'POSTING_TOPIC_TITLE' => ($mode != 'newtopic') ? $post_info['topic_title'] : '',
    'U_VIEW_FORUM' => url()->forum($forum_id, $forum_name),

    'USERNAME' => @$username,
    'CAPTCHA_HTML' => (IS_GUEST && !config()->get('forum.captcha.disabled')) ? bb_captcha('get') : '',
    'SUBJECT' => $subject,
    'MESSAGE' => $message,

    'POSTER_RGROUPS' => !empty($poster_rgroups) ? $poster_rgroups : '',
    'ATTACH_RG_SIG' => $switch_rg_sig ?: false,

    'U_VIEWTOPIC' => ($mode == 'reply') ? url()->topic($topic_id, $post_info['topic_title'], ['postorder' => 'desc']) : '',

    'S_NOTIFY_CHECKED' => $notify_user ? 'checked' : '',
    'S_ROBOTS_CHECKED' => $robots_indexing ? 'checked' : '',
    'SHOW_ANONYMOUS_CHECKBOX' => $forum_allows_anonymous && !IS_GUEST,
    'ANONYMOUS_MODE_LABEL' => ($mode == 'newtopic' || $mode == 'new_rel') ? __('ANONYMOUS_TOPIC') : __('ANONYMOUS_REPLY'),
    'S_ANONYMOUS_CHECKED' => $anonymous_mode ? 'checked' : '',
    'SWITCH_TYPE_TOGGLE' => !empty($topic_type_toggle),
    'S_TYPE_TOGGLE' => $topic_type_toggle,
    'S_TOPIC_ID' => $topic_id,
    'S_POST_ACTION' => POSTING_URL,
    'S_HIDDEN_FORM_FIELDS' => $hidden_form_fields,
]);

if ($mode == 'newtopic' || $post_data['first_post']) {
    template()->assign_var('POSTING_SUBJECT');

    // Attachment upload form (only for tracker forums with attachment permissions)
    if ($post_info['allow_reg_tracker'] && $is_auth['auth_attachments']) {
        $attach_ext_id = $post_info['attach_ext_id'] ?? 0;
        $file_attached = !empty($attach_ext_id);

        template()->assign_var('ATTACHBOX');
        template()->assign_vars([
            'TPL_ADD_ATTACHMENT' => true,
            'S_FORM_ENCTYPE' => 'enctype="multipart/form-data"',
            'FILESIZE' => config()->get('tracker.attach.max_size'),
            'RULES' => __('ALLOWED_EXTENSIONS') . ': .' . implode(', .', config()->get('tracker.attach.allowed_ext'))
                . '<br />' . __('MAX_FILE_SIZE') . ': ' . humn_size(config()->get('tracker.attach.max_size')),
        ]);

        if ($file_attached && $mode == 'editpost') {
            // Author can download the original torrent (without a passkey)
            $dl_url = DL_URL . $topic_id . '/';
            if ($attach_ext_id == TORRENT_EXT_ID && TorrentPier\Topic\Guard::isAuthor($post_info['topic_poster'])) {
                $dl_url .= '?original';
            }

            template()->assign_vars([
                'FILE_ATTACHED' => true,
                'ATTACH_ROW' => [[
                    'FILE_NAME' => htmlCHR(TorrentPier\Attachment::getDownloadFilename($topic_id, $post_info['topic_title'])),
                    'ATTACH_FILENAME' => $topic_id,
                    'U_VIEW_ATTACHMENT' => $dl_url,
                ]],
            ]);
        }
    }
}

// Update post time
if ($mode == 'editpost' && $post_data['last_post'] && !$post_data['first_post']) {
    template()->assign_vars([
        'SHOW_UPDATE_POST_TIME' => ($is_auth['auth_mod'] || ($post_data['poster_post'] && $post_info['post_time'] + 3600 * 3 > TIMENOW)),
        'UPDATE_POST_TIME_CHECKED' => ($post_data['poster_post'] && ($post_info['post_time'] + 3600 * 2 > TIMENOW)),
    ]);
}

// Topic review
if ($mode == 'reply' && $is_auth['auth_read']) {
    TorrentPier\Legacy\Post::topic_review($topic_id);
}

require PAGE_HEADER;

template()->pparse('body');

require PAGE_FOOTER;

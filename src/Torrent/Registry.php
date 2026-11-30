<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Torrent;

use Arokettu\Bencode\Bencode;
use Arokettu\Bencode\Bencode\Collection;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Nette\Database\DriverException;
use Nette\Database\UniqueConstraintViolationException;
use TorrentPier\Attachment;
use TorrentPier\TorrServerAPI;

/**
 * Torrent registration on the tracker.
 */
class Registry
{
    use HelperTrait;

    /**
     * Register torrent on tracker.
     *
     * @param int $topicId Topic ID
     * @param string $mode Registration mode (request, newtopic, or empty)
     * @param int $torStatus Initial torrent status
     * @param int $regTime Registration timestamp
     * @throws BindingResolutionException
     * @return bool True on success
     */
    public static function register(int $topicId, string $mode = '', int $torStatus = TOR_NOT_APPROVED, $regTime = TIMENOW): bool
    {
        self::regMode($mode);

        $torrent = self::getTorrentInfo($topicId);

        $topic_id = $torrent['topic_id'];
        $forum_id = $torrent['forum_id'];
        $poster_id = $torrent['topic_poster'];

        $info_hash = $info_hash_v2 = null;
        $info_hash_sql = $info_hash_v2_sql = $info_hash_where = null;

        if ($torrent['attach_ext_id'] !== TORRENT_EXT_ID) {
            self::errorExit(__('NOT_TORRENT'));
        }
        if (!$torrent['allow_reg_tracker']) {
            self::errorExit(__('REG_NOT_ALLOWED_IN_THIS_FORUM'));
        }
        if ($torrent['tracker_status']) {
            self::errorExit(__('ALREADY_REG'));
        }

        self::checkAuth($forum_id, $torrent['topic_poster']);

        $filename = Attachment::getPath($topic_id);

        if (!files()->isFile($filename)) {
            self::errorExit(__('ERROR_NO_ATTACHMENT') . '<br /><br />' . htmlCHR($filename));
        }

        $file_contents = files()->get($filename);

        try {
            $tor = Bencode::decode($file_contents, dictType: Collection::ARRAY);
        } catch (Exception $e) {
            self::errorExit(htmlCHR(__('TORFILE_INVALID') . ': ' . $e->getMessage()));
        }

        if (!\is_array($tor)) {
            self::errorExit(__('TORFILE_INVALID'));
        }

        if (config()->get('bt_check_announce_url')) {
            $announce_urls = [];
            include INC_DIR . '/torrent_announce_urls.php';

            $ann = isset($tor['announce']) && \is_string($tor['announce']) ? $tor['announce'] : '';
            $announce_urls['main_url'] = config()->get('bt_announce_url');

            if (!$ann || !\in_array($ann, $announce_urls)) {
                $msg = \sprintf(__('INVALID_ANN_URL'), htmlspecialchars($ann), $announce_urls['main_url']);
                self::errorExit($msg);
            }
            unset($announce_urls);
        }

        $info = $tor['info'] ?? null;

        if (!\is_array($info) || !isset($info['name'], $info['piece length']) || !\is_string($info['name']) || !is_numeric($info['piece length']) || $info['piece length'] <= 0) {
            self::errorExit(__('TORFILE_INVALID'));
        }

        $bt_v1 = isset($info['pieces']) && \is_string($info['pieces']);
        $bt_v2 = isset($info['meta version'], $info['file tree'])
            && $info['meta version'] === 2
            && \is_array($info['file tree']);

        if (!$bt_v1 && !$bt_v2) {
            self::errorExit(__('TORFILE_INVALID'));
        }

        if (config()->get('tracker.disabled_v1_torrents') && $bt_v1 && !$bt_v2) {
            self::errorExit(__('BT_V1_ONLY_DISALLOWED'));
        }

        if (config()->get('tracker.disabled_v2_torrents') && !$bt_v1 && $bt_v2) {
            self::errorExit(__('BT_V2_ONLY_DISALLOWED'));
        }

        $totallen = 0.0;

        if ($bt_v2) {
            $fileTreeSize = function (array $array, int $depth = 0) use (&$fileTreeSize): float {
                if ($depth > 64) {
                    self::errorExit(__('TORFILE_INVALID'));
                }
                $size = 0.0;
                foreach ($array as $value) {
                    if (!\is_array($value)) {
                        self::errorExit(__('TORFILE_INVALID'));
                    }
                    if (!isset($value[''])) {
                        $size += $fileTreeSize($value, $depth + 1);
                    } else {
                        if (
                            !\is_array($value[''])
                            || !isset($value['']['length'])
                            || !is_numeric($value['']['length'])
                            || (float)$value['']['length'] < 0
                        ) {
                            self::errorExit(__('TORFILE_INVALID'));
                        }
                        $size += (float)$value['']['length'];
                    }
                }

                return $size;
            };

            $totallen = $fileTreeSize($info['file tree']);
        }

        if ($bt_v1) {
            if (isset($info['length'])) {
                if (!is_numeric($info['length']) || (float)$info['length'] < 0) {
                    self::errorExit(__('TORFILE_INVALID'));
                }
                $v1len = (float)$info['length'];
            } elseif (isset($info['files']) && \is_array($info['files'])) {
                $v1len = 0.0;
                foreach ($info['files'] as $f) {
                    if (!\is_array($f)) {
                        self::errorExit(__('TORFILE_INVALID'));
                    }
                    if (!isset($f['attr']) || $f['attr'] !== 'p') {
                        if (!isset($f['length']) || !is_numeric($f['length']) || (float)$f['length'] < 0) {
                            self::errorExit(__('TORFILE_INVALID'));
                        }
                        $v1len += (float)$f['length'];
                    }
                }
            } else {
                self::errorExit(__('TORFILE_INVALID'));
            }

            if (!$bt_v2) {
                $totallen = $v1len;
            }
        }

        if (config()->get('bt_disable_dht')) {
            $tor['info']['private'] = 1;
            $info['private'] = 1;
            files()->put($filename, Bencode::encode($tor));
        }

        $hashConditions = [];

        if ($bt_v1) {
            $info_hash = hash('sha1', Bencode::encode($info), true);
            $info_hash_hex = bin2hex($info_hash);
            $hashConditions[] = "info_hash = UNHEX('{$info_hash_hex}')";
        }

        if ($bt_v2) {
            $info_hash_v2 = hash('sha256', Bencode::encode($info), true);
            $info_hash_v2_hex = bin2hex($info_hash_v2);
            $hashConditions[] = "info_hash_v2 = UNHEX('{$info_hash_v2_hex}')";
        }

        $info_hash_where = 'WHERE ' . implode(' OR ', $hashConditions);

        if ($row = DB()->fetch_row('SELECT topic_id FROM ' . BB_BT_TORRENTS . " {$info_hash_where} LIMIT 1")) {
            $msg = \sprintf(__('BT_REG_FAIL_SAME_HASH'), TOPIC_URL . $row['topic_id']);
            set_die_append_msg($forum_id, $topic_id);
            bb_die($msg);
        }

        $size = \sprintf('%.0f', (float)$totallen);

        try {
            DB()->table(BB_BT_TORRENTS)->insert([
                'info_hash' => $info_hash,
                'info_hash_v2' => $info_hash_v2,
                'poster_id' => $poster_id,
                'topic_id' => $topic_id,
                'forum_id' => $forum_id,
                'size' => $size,
                'reg_time' => $regTime,
                'tor_status' => $torStatus,
            ]);
        } catch (UniqueConstraintViolationException) {
            self::errorExit(__('BT_REG_FAIL_SAME_HASH'));
        } catch (DriverException) {
            bb_die(__('BT_REG_FAIL'));
        }

        if (config()->get('services.torrserver.enabled')) {
            $torrServer = new TorrServerAPI;
            if ($torrServer->uploadTorrent($filename, TORRENT_MIMETYPE)) {
                $torrServer->saveM3U($topic_id, bin2hex($info_hash ?? $info_hash_v2));
            }
        }

        // Update tracker status
        DB()->table(BB_TOPICS)
            ->where('topic_id', $topic_id)
            ->update(['tracker_status' => 1]);

        // Set DL-Type for a topic
        if (config()->get('bt_set_dltype_on_tor_reg')) {
            DB()->table(BB_TOPICS)
                ->where('topic_id', $topic_id)
                ->update(['topic_dl_type' => TOPIC_DL_TYPE_DL]);
        }

        // Bump topic
        if (config()->get('tracker.tor_topic_up')) {
            DB()->query('UPDATE ' . BB_TOPICS . ' SET topic_last_post_time = GREATEST(topic_last_post_time, ' . (TIMENOW - 3 * 86400) . ") WHERE topic_id = {$topic_id}");
        }

        $reg_mode = self::regMode();
        if ($reg_mode === 'request' || $reg_mode === 'newtopic') {
            set_die_append_msg($forum_id, $topic_id);
            bb_die(\sprintf(__('BT_REGISTERED'), DL_URL . $topic_id . '/'));
        }

        return true;
    }

    /**
     * Unregister torrent from tracker.
     *
     * @param int $topicId Topic ID
     * @param string $mode Unregistration mode
     */
    public static function unregister(int $topicId, string $mode = ''): void
    {
        $torrent = self::getTorrentInfo($topicId);

        if ($mode === 'request') {
            if (!$torrent['tracker_status']) {
                bb_die(__('BT_UNREGISTERED_ALREADY'));
            }
            self::checkAuth($torrent['forum_id'], $torrent['topic_poster']);
        }

        // Unset DL-Type for a topic
        if (config()->get('bt_unset_dltype_on_tor_unreg')) {
            DB()->table(BB_TOPICS)
                ->where('topic_id', $topicId)
                ->update(['topic_dl_type' => TOPIC_DL_TYPE_NORMAL]);
        }

        // Remove peers from the tracker
        DB()->table(BB_BT_TRACKER)->where('topic_id', $topicId)->delete();

        // TorrServer integration
        if (config()->get('services.torrserver.enabled')) {
            $torrServer = new TorrServerAPI;
            $torrServer->removeM3U($topicId);
        }

        // Delete torrent
        DB()->table(BB_BT_TORRENTS)->where('topic_id', $topicId)->delete();

        // Update tracker_status
        DB()->table(BB_TOPICS)
            ->where('topic_id', $topicId)
            ->update(['tracker_status' => 0]);

        if ($mode == 'request') {
            set_die_append_msg($torrent['forum_id'], $topicId);
            bb_die(__('BT_UNREGISTERED'));
        }
    }

    /**
     * Auto-register torrent with appropriate status based on premod settings.
     * Determines initial status based on user's verified releases in the forum section.
     *
     * @param int $topicId Topic ID
     * @param int $userId User ID (poster)
     * @param int $forumId Forum ID
     * @param int|null $forumParent Parent forum ID (for section-based premod check)
     * @return bool True if registered, false if already registered or disabled
     */
    public static function autoRegister(int $topicId, int $userId, int $forumId, ?int $forumParent = null): bool
    {
        if (!config()->get('bt_newtopic_auto_reg')) {
            return false;
        }

        // Already registered
        if (DB()->table(BB_BT_TORRENTS)->where('topic_id', $topicId)->fetch()) {
            return false;
        }

        $torStatus = TOR_NOT_APPROVED;

        if (config()->get('premod') && !IS_AM) {
            // Get section forums (parent and siblings)
            $sectionParent = $forumParent ?: $forumId;
            $sectionForums = DB()->table(BB_FORUMS)
                ->where('forum_parent', $sectionParent)
                ->fetchPairs('forum_id', 'forum_id');

            $forumIds = array_values($sectionForums);
            if (!\in_array($forumId, $forumIds)) {
                $forumIds[] = $forumId;
            }

            // Check if a user has verified releases in the section
            $hasVerified = DB()->table(BB_BT_TORRENTS)
                ->where('poster_id', $userId)
                ->where('forum_id', $forumIds)
                ->where('tor_status', [TOR_APPROVED, TOR_DOUBTFUL, TOR_TMP])
                ->fetch();

            $torStatus = $hasVerified ? TOR_NOT_APPROVED : TOR_PREMOD;
        }

        return self::register($topicId, 'newtopic', $torStatus);
    }

    /**
     * Delete torrent completely.
     *
     * @param int $topicId Topic ID
     * @param string $mode Deletion mode
     */
    public static function delete(int $topicId, string $mode = ''): void
    {
        self::regMode($mode);

        $torrent = self::getTorrentInfo($topicId);

        $forum_id = $torrent['forum_id'];
        $poster_id = $torrent['topic_poster'];

        if ($torrent['attach_ext_id'] !== TORRENT_EXT_ID) {
            bb_die(__('NOT_TORRENT'));
        }

        self::checkAuth($forum_id, $poster_id);
        self::unregister($topicId);

        // Log action
        log_action()->mod('mod_topic_tor_delete', [
            'forum_id' => $torrent['forum_id'],
            'topic_id' => $torrent['topic_id'],
            'topic_title' => $torrent['topic_title'],
        ]);
    }
}

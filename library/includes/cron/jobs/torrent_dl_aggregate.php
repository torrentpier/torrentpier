<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

// Aggregate download counts from bb_torrent_dl to bb_topics
// Then clear daily tracking tables

$new_dl_table = 'new_torrent_dl';
$old_dl_table = 'old_torrent_dl';

DB()->query("DROP TABLE IF EXISTS {$new_dl_table}, {$old_dl_table}");
DB()->query("CREATE TABLE {$new_dl_table} LIKE " . BB_TORRENT_DL);
DB()->query('RENAME TABLE ' . BB_TORRENT_DL . " TO {$old_dl_table}, {$new_dl_table} TO " . BB_TORRENT_DL);

DB()->query('
	UPDATE ' . BB_TOPICS . " t
	INNER JOIN (
		SELECT topic_id, COUNT(*) AS cnt
		FROM {$old_dl_table}
		GROUP BY topic_id
	) d ON (d.topic_id = t.topic_id)
	SET t.download_count = t.download_count + d.cnt
");

DB()->query("DROP TABLE IF EXISTS {$old_dl_table}");
DB()->query('TRUNCATE TABLE ' . BB_USER_DL_DAY);

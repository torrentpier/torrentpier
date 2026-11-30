<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

$smilies = [];

$rowset = DB()->fetch_rowset('SELECT * FROM ' . BB_SMILIES);
sort($rowset);

foreach ($rowset as $smile) {
    $repl = ' <img class="smile" src="' . htmlCHR(FORUM_PATH . config()->get('smilies_path') . '/' . $smile['smile_url']) . '" alt="' . htmlCHR($smile['code']) . '" title="' . htmlCHR($smile['emoticon']) . '" align="absmiddle" border="0" />';
    $smilies['orig'][] = '#(?<=^|\W)' . preg_quote($smile['code'], '#') . '(?=$|\W)#';
    $smilies['repl'][] = strtr($repl, ['\\' => '\\\\', '$' => '\\$']);
    $smilies['smile'][] = $smile;
}

$this->store('smile_replacements', $smilies);

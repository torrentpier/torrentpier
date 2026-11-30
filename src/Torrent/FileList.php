<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Torrent;

/**
 * Parses and displays a file list from torrent files (v1 and v2).
 */
class FileList
{
    public array $tor_decoded = [];
    public array $files_ary = [
        '/' => [],
    ];
    public bool $multiple = false;
    public string $root_dir = '';

    /**
     * Constructor
     */
    public function __construct($decoded_file_contents)
    {
        $this->tor_decoded = $decoded_file_contents;
    }

    /**
     * Fetching a file list
     */
    public function get_filelist(): string
    {
        if (!isset($this->tor_decoded['info']) || !\is_array($this->tor_decoded['info'])) {
            return '';
        }

        $info = &$this->tor_decoded['info'];
        if (isset($info['meta version'], $info['file tree'])) {
            if ($info['meta version'] === 2 && \is_array($info['file tree'])) {
                return $this->fileTreeList($info['file tree'], \is_string($info['name'] ?? null) ? $info['name'] : '', (int)(config()->get('forum.flist_timeout') ?? 0));
            }
        }

        $this->build_filelist_array();

        if ($this->multiple) {
            if (isset($this->files_ary['/'])) {
                if (!empty($this->files_ary['/'])) {
                    $this->files_ary += $this->files_ary['/'];
                }
                unset($this->files_ary['/']);
            }
            $filelist = html()->array2html($this->files_ary);

            return "<div class=\"tor-root-dir\">{$this->root_dir}</div>{$filelist}";
        }

        return implode('', $this->files_ary['/']);
    }

    /**
     * File list generation for v2 supported torrents
     */
    public function fileTreeList(array $array, string $name = '', int $timeout = 0, bool $child = false, int $depth = 0): string
    {
        $allItems = '';

        if ($depth > 64 || ($timeout && time() > (TIMENOW + $timeout))) {
            bb_die("Timeout, too many nested files/directories for file listing, aborting after \n{$depth} recursive calls.");
        }

        foreach ($array as $key => $value) {
            if (!\is_array($value)) {
                continue;
            }
            $key = clean_tor_dirname((string)$key);
            if (!isset($value[''])) {
                $html_v2 = $this->fileTreeList($value, timeout: $timeout, child: true, depth: $depth + 1);
                $allItems .= "<li><span class=\"b\">{$key}</span><ul>{$html_v2}</ul></li>";
            } else {
                $length = \is_array($value['']) && isset($value['']['length']) && is_numeric($value['']['length']) ? (float)$value['']['length'] : 0;
                $allItems .= "<li><span>{$key}<i>{$length}</i></span></li>";
            }
        }

        if (!$child) {
            return '<div class="tor-root-dir">' . (empty($allItems) ? '' : htmlCHR($name)) . '</div><ul class="tree-root">' . $allItems . '</ul>';
        }

        return $allItems;
    }

    /**
     * Forming a file list
     */
    private function build_filelist_array(): void
    {
        if (!isset($this->tor_decoded['info']) || !\is_array($this->tor_decoded['info'])) {
            return;
        }

        $info = &$this->tor_decoded['info'];

        if (isset($info['name.utf-8']) && \is_string($info['name.utf-8'])) {
            $info['name'] = &$info['name.utf-8'];
        }

        if (isset($info['files']) && \is_array($info['files'])) {
            $this->root_dir = isset($info['name']) && \is_string($info['name']) ? clean_tor_dirname($info['name']) : '...';
            $this->multiple = true;

            foreach ($info['files'] as $f) {
                if (!\is_array($f)) {
                    continue;
                }
                if (isset($f['path.utf-8']) && \is_array($f['path.utf-8'])) {
                    $f['path'] = &$f['path.utf-8'];
                }
                if (!isset($f['path']) || !\is_array($f['path']) || empty($f['path'])) {
                    continue;
                }
                if (isset($f['attr']) && $f['attr'] === 'p') {
                    continue;
                }

                $f['path'] = array_values($f['path']);

                $structure = array_deep($f['path'], 'clean_tor_dirname', timeout: config()->get('forum.flist_timeout'));
                if (isset($structure['timeout'])) {
                    bb_die("Timeout, too many nested files/directories for file listing, aborting after \n{$structure['recs']} recursive calls.\nNesting level: " . \count($info['files'], COUNT_RECURSIVE));
                }

                $length = isset($f['length']) && is_numeric($f['length']) ? (float)$f['length'] : 0;
                $subdir_count = \count($f['path']) - 1;

                if ($subdir_count > 0) {
                    $name = array_pop($f['path']);
                    $cur_files_ary = &$this->files_ary;

                    for ($i = 0, $j = 1; $i < $subdir_count; $i++, $j++) {
                        $subdir = $f['path'][$i];

                        if (!isset($cur_files_ary[$subdir]) || !\is_array($cur_files_ary[$subdir])) {
                            $cur_files_ary[$subdir] = [];
                        }
                        $cur_files_ary = &$cur_files_ary[$subdir];

                        if ($j === $subdir_count) {
                            if (\is_string($cur_files_ary)) {
                                break;
                            }
                            $cur_files_ary[] = "{$name} <i>{$length}</i>";
                        }
                    }
                } else {
                    $name = $f['path'][0];
                    $this->files_ary['/'][] = "{$name} <i>{$length}</i>";
                }
            }

            if (!empty($this->files_ary['/'])) {
                natsort($this->files_ary['/']);
            }
            $this->sortSubdirs($this->files_ary);
        } else {
            $name = isset($info['name']) && \is_string($info['name']) ? clean_tor_dirname($info['name']) : '';
            $length = isset($info['length']) && is_numeric($info['length']) ? (float)$info['length'] : 0;
            if ($name !== '') {
                $this->files_ary['/'][] = "{$name} <i>{$length}</i>";
                natsort($this->files_ary['/']);
            }
        }
    }

    private function sortSubdirs(array &$ary): void
    {
        foreach ($ary as $key => &$val) {
            if ($key === '/' || !\is_array($val)) {
                continue;
            }
            $this->sortSubdirs($val);
            asort($val);
        }
        unset($val);
    }
}

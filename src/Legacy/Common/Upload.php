<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Legacy\Common;

use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use RuntimeException;
use TorrentPier\Attachment;
use TorrentPier\Data\FileExtensions;
use TorrentPier\Image\ImageService;

/**
 * Class Upload
 * @package TorrentPier\Legacy\Common
 */
class Upload
{
    /**
     * Default config pattern
     */
    public array $cfg = [
        'max_size' => 0,
        'max_width' => 0,
        'max_height' => 0,
        'allowed_ext' => [],
        'upload_path' => '',
        'up_allowed' => false,
    ];

    /**
     * File params pattern
     */
    public array $file = [
        'name' => '',
        'full_path' => '',
        'type' => '',
        'size' => 0,
        'tmp_name' => '',
        'error' => UPLOAD_ERR_NO_FILE,
    ];

    public $file_ext = '';
    public $file_ext_id = '';

    /**
     * File size
     */
    public int $file_size = 0;

    /**
     * Store caught errors while uploading
     */
    public array $errors = [];

    /**
     * Image types array
     *
     * @see https://www.php.net/manual/en/image.constants.php
     * @var array|string[]
     */
    public array $img_types = [
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_BMP => 'bmp',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_AVIF => 'avif',
    ];

    /**
     * Initialize uploader
     * @throws BindingResolutionException
     */
    public function init(array $cfg = [], array $post_params = [], bool $uploaded_only = true): bool
    {
        $this->cfg = array_merge($this->cfg, $cfg);
        $this->file = $post_params;

        // Check upload allowed
        if (!$this->cfg['up_allowed']) {
            $this->errors[] = __('UPLOAD_ERROR_COMMON_DISABLED');

            return false;
        }

        // Handling errors while uploading
        if (isset($this->file['error']) && ($this->file['error'] !== UPLOAD_ERR_OK)) {
            if (isset(__('UPLOAD_ERRORS')[$this->file['error']])) {
                $this->errors[] = __('UPLOAD_ERROR_COMMON') . '<br/><br/>' . __('UPLOAD_ERRORS')[$this->file['error']];
            } else {
                $this->errors[] = __('UPLOAD_ERROR_COMMON');
            }

            return false;
        }

        // Check file exists
        if (!files()->exists($this->file['tmp_name'])) {
            $this->errors[] = 'Uploaded file does not exist';

            return false;
        }

        // Check file is not empty
        if (!$this->file_size = files()->size($this->file['tmp_name'])) {
            $this->errors[] = 'Uploaded file is empty';

            return false;
        }

        // is_uploaded_file
        if ($uploaded_only && !is_uploaded_file($this->file['tmp_name'])) {
            $this->errors[] = 'Not uploaded file';

            return false;
        }

        // Got file extension
        $file_name_ary = explode('.', $this->file['name']);
        $this->file_ext = strtolower(end($file_name_ary));

        // Actions for images [E.g. Change avatar]
        if ($this->cfg['max_width'] || $this->cfg['max_height']) {
            $maxRawBytes = max((int)$this->cfg['max_size'] * 10, 10 * 1024 * 1024);
            if ($this->file_size > $maxRawBytes) {
                $this->errors[] = \sprintf(__('UPLOAD_ERROR_SIZE'), humn_size($maxRawBytes));

                return false;
            }

            if ($img_info = getimagesize($this->file['tmp_name'])) {
                [$width, $height, $type] = $img_info;

                // redefine ext
                if (!$width || !$height || !$type || !isset($this->img_types[$type])) {
                    $this->errors[] = __('UPLOAD_ERROR_FORMAT');

                    return false;
                }
                if ($width * $height > 25_000_000) {
                    $this->errors[] = \sprintf(__('UPLOAD_ERROR_DIMENSIONS'), $this->cfg['max_width'], $this->cfg['max_height']);

                    return false;
                }
                $this->file_ext = $this->img_types[$type];
                if (!\in_array($this->file_ext, $this->cfg['allowed_ext'], true)) {
                    $this->errors[] = \sprintf(__('UPLOAD_ERROR_NOT_ALLOWED'), htmlCHR($this->file_ext));

                    return false;
                }

                // Resize image to fit max dimensions (always resize for avatars to optimize file size)
                try {
                    $maxWidth = $this->cfg['max_width'] ?: null;
                    $maxHeight = $this->cfg['max_height'] ?: null;

                    ImageService::read($this->file['tmp_name'])
                        ->scaleDown($maxWidth, $maxHeight)
                        ->encodeUsingFileExtension($this->file_ext)
                        ->save($this->file['tmp_name']);

                    // Update file size after resize
                    clearstatcache(true, $this->file['tmp_name']);
                    $this->file_size = files()->size($this->file['tmp_name']);

                    // If still too large, try to compress with lower quality
                    if ($this->cfg['max_size'] && $this->file_size > $this->cfg['max_size']) {
                        $this->compressToMaxSize($this->file['tmp_name'], $this->cfg['max_size']);
                        clearstatcache(true, $this->file['tmp_name']);
                        $this->file_size = files()->size($this->file['tmp_name']);
                    }
                } catch (Exception $e) {
                    $this->errors[] = \sprintf(__('UPLOAD_ERROR_DIMENSIONS'), $this->cfg['max_width'], $this->cfg['max_height']);

                    return false;
                }
            } else {
                $this->errors[] = __('UPLOAD_ERROR_NOT_IMAGE');

                return false;
            }
        }

        // Check file size (after image processing or for non-images)
        if ($this->cfg['max_size'] && $this->file_size > $this->cfg['max_size']) {
            $this->errors[] = \sprintf(__('UPLOAD_ERROR_SIZE'), humn_size($this->cfg['max_size']));

            return false;
        }

        // Check extension
        $this->file_ext_id = FileExtensions::getId($this->file_ext);

        if ($this->file_ext_id === null || !\in_array($this->file_ext, $this->cfg['allowed_ext'], true)) {
            $this->errors[] = \sprintf(__('UPLOAD_ERROR_NOT_ALLOWED'), htmlCHR($this->file_ext));

            return false;
        }

        return true;
    }

    /**
     * Store uploaded file
     */
    public function store(string $mode, array $params = []): bool
    {
        switch ($mode) {
            case 'avatar':
                delete_avatar($params['user_id'], $params['avatar_ext_id']);
                $file_path = get_avatar_path($params['user_id'], $this->file_ext_id);
                break;
            case 'attach':
                $file_path = Attachment::getPath($params['topic_id']);
                break;
            default:
                throw new RuntimeException("Invalid upload mode: {$mode}");
        }

        return $this->_move($file_path);
    }

    /**
     * Move file to target path
     *
     * @throws BindingResolutionException
     * @return bool
     */
    public function _move($file_path)
    {
        $dir = \dirname($file_path);
        if (!files()->exists($dir)) {
            if (!files()->ensureDirectoryExists($dir)) {
                $this->errors[] = 'Cannot create upload directory';

                return false;
            }
        }

        if (!files()->move($this->file['tmp_name'], $file_path)) {
            if (!files()->copy($this->file['tmp_name'], $file_path)) {
                $this->errors[] = 'Cannot copy tmp file';

                return false;
            }
            files()->delete($this->file['tmp_name']);
        }
        files()->chmod($file_path, 0664);

        return files()->exists($file_path);
    }

    /**
     * Compress image to fit max file size by reducing quality
     * @throws BindingResolutionException
     */
    private function compressToMaxSize(string $path, int $maxSize): void
    {
        $quality = 85;
        $minQuality = 30;

        clearstatcache(true, $path);
        while (files()->size($path) > $maxSize && $quality > $minQuality) {
            $quality = max($quality - 10, $minQuality);
            ImageService::read($path)->encodeUsingFileExtension($this->file_ext, quality: $quality)->save($path);
            clearstatcache(true, $path);
        }
    }
}

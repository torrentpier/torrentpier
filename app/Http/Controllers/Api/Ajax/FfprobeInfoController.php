<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\Ajax;

use App\Http\Controllers\Api\Ajax\Concerns\AjaxResponse;
use Illuminate\Contracts\Container\BindingResolutionException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TorrentPier\Topic\Guard;
use TorrentPier\TorrServerAPI;

/**
 * FFprobe Info Controller
 *
 * Gets media file information from TorrServer.
 */
class FfprobeInfoController
{
    use AjaxResponse;

    protected string $action = 'ffprobe_info';

    /**
     * @throws BindingResolutionException
     */
    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        if (!config()->get('services.torrserver.enabled')) {
            return $this->error(__('MODULE_OFF'));
        }

        if (IS_GUEST) {
            return $this->error(__('NEED_TO_LOGIN_FIRST'));
        }

        $body = $request->getParsedBody() ?? [];

        $topicIdRaw = $body['topic_id'] ?? '';
        if (empty($topicIdRaw) || !is_numeric($topicIdRaw)) {
            return $this->error(__('INVALID_TOPIC_ID'));
        }
        $topicId = (int)$topicIdRaw;

        $fileIndexRaw = $body['file_index'] ?? null;
        if (!is_numeric($fileIndexRaw) || (int)$fileIndexRaw < 0) {
            return $this->error(__('TORRSERVER_INVALID_REQUEST'));
        }
        $fileIndex = (int)$fileIndexRaw;

        $tor = DB()->fetch_row('
            SELECT forum_id, info_hash, info_hash_v2, tor_status, poster_id
            FROM ' . BB_BT_TORRENTS . "
            WHERE topic_id = {$topicId}
            LIMIT 1
        ");
        if (!$tor) {
            return $this->error(__('INVALID_TOPIC_ID_DB'));
        }

        $isAuth = auth(AUTH_ALL, (int)$tor['forum_id'], userdata());
        if (empty($isAuth['auth_download'])) {
            return $this->error(__('SORRY_AUTH_VIEW_ATTACH'));
        }

        $torStatus = $tor['tor_status'];
        if (!IS_AM && isset(config()->get('tracker.tor_frozen')[$torStatus]) && !(isset(config()->get('tracker.tor_frozen_author_download')[$torStatus]) && Guard::isAuthor($tor['poster_id']))) {
            return $this->error(__('TOR_STATUS_FORBIDDEN') . __('TOR_STATUS_NAME')[$torStatus]);
        }

        $infoHash = bin2hex((string)($tor['info_hash'] ?: $tor['info_hash_v2']));
        if ($infoHash === '' || !ctype_xdigit($infoHash)) {
            return $this->error(__('TORRSERVER_INVALID_REQUEST'));
        }

        $isAudio = isset($body['is_audio']) && $body['is_audio'];

        $ffpInfo = new TorrServerAPI()->getFfpInfo($infoHash, $fileIndex, $topicId);
        if (!$ffpInfo || !isset($ffpInfo->{$fileIndex})) {
            return $this->error(__('TORRSERVER_UNAVAILABLE'));
        }

        $ffpInfo = $ffpInfo->{$fileIndex};
        $responseData = ['file_index' => $fileIndex];

        if (isset($ffpInfo->streams)) {
            $videoCodecInfo = null;
            $videoCodecIndex = array_search('video', array_column($ffpInfo->streams, 'codec_type'));
            if (\is_int($videoCodecIndex)) {
                $videoCodecInfo = $ffpInfo->streams[$videoCodecIndex];
            }

            $audioTracks = array_filter($ffpInfo->streams, fn ($e) => $e->codec_type === 'audio');

            $audioDub = array_map(/**
             * @throws BindingResolutionException
             */ function ($stream) {
                $result = '<span class="warnColor2">' . \sprintf(__('AUDIO_TRACK'), (!isset($stream->index) || $stream->index === 0) ? 1 : (int)$stream->index) . '</span><br/>';

                if (isset($stream->tags->language)) {
                    $lang = htmlCHR(mb_strtoupper((string)$stream->tags->language, DEFAULT_CHARSET));
                    if (isset($stream->tags->title)) {
                        $result .= '<b>' . $lang . ' (' . htmlCHR((string)$stream->tags->title) . ')</b>';
                    } else {
                        $result .= '<b>' . $lang . '</b>';
                    }
                    $result .= '<br/>';
                }

                if (!empty($stream->codec_name)) {
                    $result .= \sprintf(__('AUDIO_CODEC'), htmlCHR((string)($stream->codec_long_name ?? '')), htmlCHR(mb_strtoupper((string)$stream->codec_name, DEFAULT_CHARSET))) . '<br/>';
                }
                if (!empty($stream->bit_rate)) {
                    $result .= \sprintf(__('BITRATE'), $this->formatBitrate((int)$stream->bit_rate)) . '<br/>';
                }
                if (!empty($stream->sample_rate)) {
                    $result .= \sprintf(__('SAMPLE_RATE'), $this->formatSampleRate((int)$stream->sample_rate)) . '<br/>';
                }
                if (!empty($stream->channels)) {
                    $result .= \sprintf(__('CHANNELS'), (int)$stream->channels) . '<br/>';
                }
                if (!empty($stream->channel_layout)) {
                    $result .= \sprintf(__('CHANNELS_LAYOUT'), htmlCHR((string)$stream->channel_layout));
                }

                return $result;
            }, $audioTracks);

            $data = [
                'filesize' => \sprintf(__('FILESIZE') . ': <b>%s</b>', humn_size((float)($ffpInfo->format->size ?? 0))),
                'resolution' => (!$isAudio && isset($videoCodecInfo)) ? \sprintf(__('RESOLUTION'), (int)($videoCodecInfo->width ?? 0) . 'x' . (int)($videoCodecInfo->height ?? 0)) : '',
                'video_codec' => (!$isAudio && isset($videoCodecInfo->codec_name)) ? \sprintf(__('VIDEO_CODEC'), htmlCHR((string)($videoCodecInfo->codec_long_name ?? '')), htmlCHR(mb_strtoupper((string)$videoCodecInfo->codec_name, DEFAULT_CHARSET))) : '',
                'audio_dub' => implode('<hr/>', $audioDub),
            ];

            // Validate output data
            $result = '<hr/>';
            if (!empty($data['resolution'])) {
                $result .= $data['resolution'] . '<br/>';
            }
            if (!empty($data['filesize'])) {
                $result .= $data['filesize'] . '<br/>';
            }
            if (!empty($data['video_codec'])) {
                $result .= $data['video_codec'];
            }
            if (!empty($data['audio_dub'])) {
                $result .= '<hr/>' . $data['audio_dub'];
            }

            $responseData['ffprobe_data'] = $result;
        }

        return $this->response($responseData);
    }

    /**
     * Format bitrate to human-readable format
     */
    private function formatBitrate(int $bitrate, string $space = '&nbsp;'): string
    {
        if ($bitrate >= 1000000) {
            $unit = 'Mbps';
            $bitrate /= 1000000;
        } elseif ($bitrate >= 1000) {
            $unit = 'kbps';
            $bitrate /= 1000;
        } else {
            $unit = 'bps';
        }

        return \sprintf('%d', commify($bitrate)) . $space . $unit;
    }

    /**
     * Format sample rate to human-readable format
     */
    private function formatSampleRate(int $sampleRate, string $space = '&nbsp;'): string
    {
        if ($sampleRate >= 1000000) {
            $unit = 'Mhz';
        } elseif ($sampleRate >= 1000) {
            $unit = 'kHz';
        } else {
            $unit = 'Hz';
        }

        return \sprintf('%.1f', commify($sampleRate)) . $space . $unit;
    }
}

<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace TorrentPier\Spam;

use Throwable;

class SpamLogger
{
    public function log(string $checkType, string $ip, string $email, string $username, SpamResult $result, ?int $userId = null): ?int
    {
        if (!config()->get('spam.logging.enabled')) {
            return null;
        }

        if ($result->isAllowed()) {
            return null;
        }

        $decisive = $result->getDecisiveProvider();

        try {
            return (int)eloquent()->table('spam_log')->insertGetId([
                'check_type' => mb_substr($checkType, 0, 20, 'UTF-8'),
                'check_ip' => mb_substr($ip, 0, 45, 'UTF-8'),
                'check_email' => mb_substr($email, 0, 255, 'UTF-8'),
                'check_username' => mb_substr($username, 0, 255, 'UTF-8'),
                'decision' => mb_substr($result->getDecision()->name, 0, 20, 'UTF-8'),
                'provider_name' => mb_substr($decisive?->providerName ?? '', 0, 100, 'UTF-8'),
                'reason' => mb_substr($decisive?->reason ?? '', 0, 500, 'UTF-8'),
                'details' => json_encode($result->toArray(), JSON_UNESCAPED_UNICODE),
                'total_time_ms' => max(0, (int)$result->getTotalTimeMs()),
                'check_time' => TIMENOW,
                'user_id' => ($userId !== null && $userId > 0) ? $userId : null,
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    public function linkPost(int $logId, int $postId): void
    {
        eloquent()->table('spam_log')
            ->where('log_id', $logId)
            ->update(['post_id' => $postId]);
    }
}

<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace TorrentPier\Auth\TwoFactor;

use Illuminate\Database\Capsule\Manager;
use Random\RandomException;
use TorrentPier\Config;

/**
 * Recovery code generation, verification, and persistence
 *
 * Codes are 8 hex characters formatted as XXXX-XXXX.
 * Stored as bcrypt hashes in JSON array.
 */
class RecoveryCodes
{
    private const int BCRYPT_COST = 10;

    public function __construct(
        private readonly Config $config,
    ) {}

    /**
     * Generate a set of recovery codes
     *
     *
     * @throws RandomException
     * @return array{plain: string[], hashed: string[]}
     */
    public function generate(int $count = 0): array
    {
        if ($count <= 0) {
            $count = (int)$this->config->get('auth.two_factor.recovery_codes_count');
        }

        $plain = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            do {
                $code = strtoupper(bin2hex(random_bytes(4)));
                $code = substr($code, 0, 4) . '-' . substr($code, 4, 4);
            } while (\in_array($code, $plain));
            $plain[] = $code;
            $hashed[] = password_hash(
                $this->normalize($code),
                PASSWORD_BCRYPT,
                ['cost' => self::BCRYPT_COST],
            );
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Verify a recovery code against stored hashes
     *
     * @return int|false Index of matched code or false
     */
    public function verify(string $code, array $hashedCodes): int|false
    {
        $normalized = $this->normalize($code);

        foreach ($hashedCodes as $index => $hash) {
            if (password_verify($normalized, $hash)) {
                return $index;
            }
        }

        return false;
    }

    /**
     * Consume a recovery code — removes it from the stored set
     *
     *
     * @throws RandomException
     * @return string[]|null New plain recovery codes if auto-regenerated, null otherwise
     */
    public function consume(int $userId, int $codeIndex, array $currentCodes): ?array
    {
        $db = eloquent();
        if ($db instanceof Manager) {
            return $db->getConnection()->transaction(function () use ($db, $userId, $codeIndex, $currentCodes): ?array {
                $row = $db->table('users')
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->first(['totp_recovery_codes']);

                $storedCodes = $row && \is_string($row->totp_recovery_codes)
                    ? (json_decode($row->totp_recovery_codes, true) ?: [])
                    : $currentCodes;

                $targetHash = $currentCodes[$codeIndex] ?? null;
                if ($targetHash !== null) {
                    $matchedIdx = array_search($targetHash, $storedCodes, true);
                    if ($matchedIdx === false) {
                        return null;
                    }
                    array_splice($storedCodes, (int)$matchedIdx, 1);
                } else {
                    array_splice($storedCodes, $codeIndex, 1);
                }

                if (empty($storedCodes)) {
                    return $this->regenerateForUser($userId);
                }

                $db->table('users')
                    ->where('user_id', $userId)
                    ->update(['totp_recovery_codes' => json_encode($storedCodes)]);

                return null;
            });
        }

        array_splice($currentCodes, $codeIndex, 1);

        if (empty($currentCodes)) {
            return $this->regenerateForUser($userId);
        }

        $db->table('users')
            ->where('user_id', $userId)
            ->update(['totp_recovery_codes' => json_encode($currentCodes)]);

        return null;
    }

    /**
     * Regenerate recovery codes for a user — replaces all existing codes
     *
     *
     * @throws RandomException
     * @return string[] Plain recovery codes for one-time display
     */
    public function regenerateForUser(int $userId): array
    {
        $codes = $this->generate();

        eloquent()->table('users')
            ->where('user_id', $userId)
            ->update(['totp_recovery_codes' => json_encode($codes['hashed'])]);

        return $codes['plain'];
    }

    /**
     * Normalize input: uppercase, remove dashes and whitespace
     */
    private function normalize(string $code): string
    {
        return strtoupper(str_replace(['-', ' '], '', trim($code)));
    }
}

<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

declare(strict_types=1);

namespace App\Bootstrap;

use Symfony\Component\HttpFoundation\IpUtils;
use TorrentPier\Application;

/**
 * Handle CDN/Proxy IP extraction from headers
 *
 * This bootstrapper extracts the real client IP address from
 * various CDN and proxy headers (Cloudflare, Fastly, Nginx, etc.)
 */
class SetTrustedProxies
{
    /**
     * @var array<string>
     */
    private array $defaultProxyHeaders = [
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
    ];

    /**
     * Bootstrap trusted proxies
     */
    public function bootstrap(Application $app): void
    {
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] ??= '';
        $_SERVER['HTTP_REFERER'] ??= '';
        $_SERVER['SERVER_NAME'] ??= getenv('SERVER_NAME') ?: '';
        $_SERVER['SERVER_ADDR'] ??= getenv('SERVER_ADDR') ?: '';

        if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
            return;
        }

        $trustedProxiesEnv = $_ENV['TRUSTED_PROXIES'] ?? getenv('TRUSTED_PROXIES');
        $trustedHeaderEnv = $_ENV['TRUSTED_PROXY_HEADER'] ?? getenv('TRUSTED_PROXY_HEADER');

        $resolvedIp = $this->resolveClientIp(
            $_SERVER,
            \is_string($trustedProxiesEnv) ? $trustedProxiesEnv : '',
            \is_string($trustedHeaderEnv) ? $trustedHeaderEnv : '',
        );

        if ($resolvedIp !== null) {
            $_SERVER['REMOTE_ADDR'] = $resolvedIp;
        }
    }

    public function resolveClientIp(array $server, string $trustedProxiesEnv, string $trustedHeaderEnv = ''): ?string
    {
        $trustedProxies = $this->parseList($trustedProxiesEnv);
        if ($trustedProxies === []) {
            return null;
        }

        $remoteAddr = \is_string($server['REMOTE_ADDR'] ?? null) ? trim($server['REMOTE_ADDR']) : '';
        if ($remoteAddr === '' || !IpUtils::checkIp($remoteAddr, $trustedProxies)) {
            return null;
        }

        $headers = $this->resolveHeaders($trustedHeaderEnv);

        foreach ($headers as $header) {
            if (!isset($server[$header]) || !\is_string($server[$header])) {
                continue;
            }

            $clientIP = $this->extractClientIP($server[$header], $header, $trustedProxies);

            if ($this->isValidPublicIP($clientIP)) {
                return $clientIP;
            }
        }

        return null;
    }

    private function parseList(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $entry): bool => $entry !== '',
        ));
    }

    private function resolveHeaders(string $trustedHeaderEnv): array
    {
        $configured = $this->parseList($trustedHeaderEnv);
        if ($configured === []) {
            return $this->defaultProxyHeaders;
        }

        $headers = [];
        foreach ($configured as $header) {
            $normalized = strtoupper(str_replace('-', '_', $header));
            if (!str_starts_with($normalized, 'HTTP_')) {
                $normalized = 'HTTP_' . $normalized;
            }
            $headers[] = $normalized;
        }

        return array_values(array_unique($headers));
    }

    private function extractClientIP(string $headerValue, string $headerName, array $trustedProxies): string
    {
        if ($headerName === 'HTTP_X_FORWARDED_FOR') {
            $ips = array_reverse(explode(',', $headerValue));
            foreach ($ips as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    return '';
                }
                if (IpUtils::checkIp($ip, $trustedProxies)) {
                    continue;
                }

                return $ip;
            }

            return '';
        }

        return trim($headerValue);
    }

    /**
     * Validate that IP is a valid public IP address
     */
    private function isValidPublicIP(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}

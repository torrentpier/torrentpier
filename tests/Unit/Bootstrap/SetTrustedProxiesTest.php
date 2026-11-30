<?php

declare(strict_types=1);

use App\Bootstrap\SetTrustedProxies;

describe('SetTrustedProxies', function () {
    it('trusts no proxy headers by default when TRUSTED_PROXIES is empty', function () {
        $bootstrapper = new SetTrustedProxies;

        $server = [
            'REMOTE_ADDR' => '8.8.8.8',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1',
            'HTTP_X_REAL_IP' => '9.9.9.9',
            'HTTP_CF_CONNECTING_IP' => '93.184.216.34',
        ];

        expect($bootstrapper->resolveClientIp($server, ''))->toBeNull()
            ->and($bootstrapper->resolveClientIp($server, '   '))->toBeNull();
    });

    it('ignores forwarded headers when REMOTE_ADDR is not a trusted proxy', function () {
        $bootstrapper = new SetTrustedProxies;

        $server = [
            'REMOTE_ADDR' => '93.184.216.34',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1',
            'HTTP_X_REAL_IP' => '8.8.8.8',
        ];

        expect($bootstrapper->resolveClientIp($server, '10.0.0.0/8,172.16.0.0/12'))->toBeNull();
    });

    it('parses X-Forwarded-For right-to-left and skips trusted proxy hops', function () {
        $bootstrapper = new SetTrustedProxies;

        $server = [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 8.8.8.8, 172.16.0.5',
        ];

        expect($bootstrapper->resolveClientIp($server, '10.0.0.0/8, 172.16.0.0/12'))->toBe('8.8.8.8');
    });

    it('rejects private or invalid rightmost untrusted IP in X-Forwarded-For', function () {
        $bootstrapper = new SetTrustedProxies;

        $privateHop = [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 192.168.1.50, 10.0.0.2',
        ];

        $malformedRight = [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1, not-an-ip',
        ];

        expect($bootstrapper->resolveClientIp($privateHop, '10.0.0.0/8'))->toBeNull()
            ->and($bootstrapper->resolveClientIp($malformedRight, '10.0.0.0/8'))->toBeNull();
    });

    it('supports X-Real-IP when X-Forwarded-For is absent', function () {
        $bootstrapper = new SetTrustedProxies;

        $server = [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_REAL_IP' => '8.8.4.4',
        ];

        expect($bootstrapper->resolveClientIp($server, '127.0.0.1'))->toBe('8.8.4.4');
    });

    it('only checks CDN headers when explicitly configured via TRUSTED_PROXY_HEADER', function () {
        $bootstrapper = new SetTrustedProxies;

        $server = [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_CF_CONNECTING_IP' => '93.184.216.34',
        ];

        expect($bootstrapper->resolveClientIp($server, '10.0.0.0/8'))->toBeNull()
            ->and($bootstrapper->resolveClientIp($server, '10.0.0.0/8', 'HTTP_CF_CONNECTING_IP'))->toBe('93.184.216.34')
            ->and($bootstrapper->resolveClientIp($server, '10.0.0.0/8', 'CF-Connecting-IP'))->toBe('93.184.216.34');
    });
});

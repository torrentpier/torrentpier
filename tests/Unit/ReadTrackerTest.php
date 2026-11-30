<?php

use TorrentPier\ReadTracker;

beforeAll(function () {
    if (!defined('COOKIE_TOPIC')) {
        define('COOKIE_TOPIC', 'bb_t');
    }
    if (!defined('COOKIE_FORUM')) {
        define('COOKIE_FORUM', 'bb_f');
    }
    if (!defined('COOKIE_PM')) {
        define('COOKIE_PM', 'bb_pm');
    }
    if (!function_exists('user')) {
        function user(): object
        {
            return new class {
                public array $data = ['user_lastvisit' => '1700000000'];
            };
        }
    }
});

beforeEach(function () {
    $_COOKIE = [];
});

afterEach(function () {
    $_COOKIE = [];
});

describe('ReadTracker', function () {
    it('returns empty tracks on malformed JSON scalar or non-string cookies', function () {
        $_COOKIE[COOKIE_TOPIC] = '"not-an-array"';
        $_COOKIE[COOKIE_FORUM] = '12345';

        $tracker = new ReadTracker;

        expect($tracker->getTopics())->toBe([])
            ->and($tracker->getForums())->toBe([])
            ->and($tracker->getLastRead(10, 2))->toBe(1700000000);

        $_COOKIE[COOKIE_TOPIC] = ['1' => '1700000500'];
        $_COOKIE[COOKIE_FORUM] = '{broken json';

        $tracker2 = new ReadTracker;

        expect($tracker2->getTopics())->toBe([])
            ->and($tracker2->getForums())->toBe([]);
    });

    it('drops SQLi payloads and non-integer keys or values from cookies', function () {
        $_COOKIE[COOKIE_TOPIC] = json_encode([
            '1 OR 1=1' => 1700000500,
            '0' => 1700000500,
            '-5' => 1700000500,
            '10' => '1700000500 OR 1=1',
            '11' => ['nested' => 1],
            '12' => true,
            '13' => 1700000600,
        ]);
        $_COOKIE[COOKIE_FORUM] = json_encode([
            '2) UNION SELECT 1' => 1700000700,
            '3' => '1700000700; DROP TABLE bb_topics',
            '4' => '1700000800',
        ]);

        $tracker = new ReadTracker;

        expect($tracker->getTopics())->toBe([13 => 1700000600])
            ->and($tracker->getForums())->toBe([4 => 1700000800])
            ->and($tracker->getLastRead(10, 3))->toBe(1700000000)
            ->and($tracker->getLastRead(13, 0))->toBe(1700000600)
            ->and($tracker->getLastRead(0, 4))->toBe(1700000800);
    });

    it('accepts valid positive integer keys and integer timestamps', function () {
        $_COOKIE[COOKIE_TOPIC] = json_encode([
            10 => 1700000100,
            20 => '1700000200',
        ]);
        $_COOKIE[COOKIE_FORUM] = json_encode([
            5 => 1700000150,
        ]);

        $tracker = new ReadTracker;

        expect($tracker->getTopics())->toBe([10 => 1700000100, 20 => 1700000200])
            ->and($tracker->getForums())->toBe([5 => 1700000150])
            ->and($tracker->getLastRead(10, 5))->toBe(1700000150)
            ->and($tracker->getLastRead(20, 5))->toBe(1700000200)
            ->and($tracker->getLastRead(99, 99))->toBe(1700000000);
    });
});

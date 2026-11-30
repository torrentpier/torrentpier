<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Captcha;

use Gregwar\Captcha\CaptchaBuilder;
use Gregwar\Captcha\PhraseBuilder;
use Override;

/**
 * Class TextCaptcha
 * @package TorrentPier\Captcha
 */
class TextCaptcha implements CaptchaInterface
{
    /**
     * CaptchaBuilder object
     */
    private CaptchaBuilder $captcha;

    /**
     * Constructor
     */
    public function __construct(array $settings)
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => request()->isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }

        $this->captcha = new CaptchaBuilder;
        $this->captcha->setScatterEffect(false);
    }

    /**
     * Returns captcha widget
     */
    #[Override]
    public function get(): string
    {
        $_SESSION['phrase'] = $this->captcha->getPhrase();
        $this->captcha->build();

        return '
            <img src=' . $this->captcha->inline() . " /><br />
            <input type='text' name='captcha_phrase' />
        ";
    }

    /**
     * Checking captcha answer
     */
    #[Override]
    public function check(): bool
    {
        $expected = $_SESSION['phrase'] ?? null;
        unset($_SESSION['phrase']);

        if (!request()->post->has('captcha_phrase') || !\is_string($expected) || $expected === '') {
            return false;
        }

        return PhraseBuilder::comparePhrases($expected, (string)request()->post->get('captcha_phrase'));
    }
}

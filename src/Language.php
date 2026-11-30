<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier;

use Illuminate\Contracts\Container\BindingResolutionException;

/**
 * Language management class
 *
 * Manages language loading and provides access to language variables.
 * Use lang() helper or __() function to access language strings.
 */
class Language
{
    public private(set) string $currentLanguage = '';
    private array $userLanguage = [];
    private array $sourceLanguage = [];
    private bool $initialized = false;
    private string $libraryLangDir;
    private string $vendorLangDir;

    public function __construct(
        private readonly Config $config,
        ?string $libraryLangDir = null,
        ?string $vendorLangDir = null,
    ) {
        $this->libraryLangDir = $libraryLangDir ?? BB_PATH . '/library/language';
        $this->vendorLangDir = $vendorLangDir ?? BB_PATH . '/vendor/torrentpier/translations/languages';
    }

    /**
     * Magic method to allow property access for backward compatibility
     */
    public function __get(string $key): mixed
    {
        return $this->get($key);
    }

    /**
     * Magic method to allow property setting for backward compatibility
     */
    public function __set(string $key, mixed $value): void
    {
        $this->set($key, $value);
    }

    /**
     * Magic method to check if a property exists
     */
    public function __isset(string $key): bool
    {
        return $this->has($key);
    }

    /**
     * Initialize language loading based on user preferences
     * Maintains compatibility with existing User.php language initialization
     */
    public function initializeLanguage(string $userLang = '', bool $forceReload = false): void
    {
        if ($this->initialized && !$forceReload) {
            return; // Prevent multiple calling, same as existing logic
        }

        // Determine language to use
        if (empty($userLang) || preg_match('/^[a-z0-9_-]+$/i', $userLang) !== 1) {
            $userLang = $this->config->get('localization.default_lang', 'en');
        }

        $this->currentLanguage = $userLang;

        // Load source language first
        $this->loadSourceLanguage();

        // Load user language
        $this->loadUserLanguage($userLang);

        // Set locale
        $locale = $this->config->get("localization.languages.{$userLang}.locale", 'en_US.UTF-8');
        setlocale(LC_ALL, $locale);
        setlocale(LC_NUMERIC, 'C');

        $this->initialized = true;
    }

    /**
     * Get a language string by key
     * Supports dot notation for nested arrays (e.g., 'DATETIME.TODAY')
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (str_contains($key, '.')) {
            return $this->getNestedValue($this->userLanguage, $key, $default);
        }

        return $this->userLanguage[$key] ?? $default;
    }

    /**
     * Get a language string from the source language
     */
    public function getSource(string $key, mixed $default = null): mixed
    {
        if (str_contains($key, '.')) {
            return $this->getNestedValue($this->sourceLanguage, $key, $default);
        }

        return $this->sourceLanguage[$key] ?? $default;
    }

    /**
     * Check if a language key exists
     */
    public function has(string $key): bool
    {
        if (str_contains($key, '.')) {
            return $this->getNestedValue($this->userLanguage, $key) !== null;
        }

        return \array_key_exists($key, $this->userLanguage);
    }

    /**
     * Get all language variables
     */
    public function all(): array
    {
        return $this->userLanguage;
    }

    /**
     * Get all source language variables
     */
    public function allSource(): array
    {
        return $this->sourceLanguage;
    }

    /**
     * Get available languages from config
     */
    public function getAvailableLanguages(): array
    {
        return $this->config->get('localization.languages', []);
    }

    /**
     * Load additional language file (for modules/extensions)
     */
    public function loadAdditionalFile(string $filename, string $language = ''): bool
    {
        if (empty($language)) {
            $language = $this->currentLanguage;
        }

        if (preg_match('/^[a-z0-9_-]+$/i', $language) !== 1 || preg_match('/^[a-z0-9_-]+$/i', $filename) !== 1) {
            return false;
        }

        $filepath = $this->findLangFile($language, $filename . '.php');
        if (!$filepath) {
            // Try source language as a fallback
            $filepath = $this->findLangFile('source', $filename . '.php');
            if (!$filepath) {
                return false;
            }
        }

        $lang = [];
        require $filepath;

        // Merge with existing language data
        $this->userLanguage = array_merge($this->userLanguage, $lang);

        return true;
    }

    /**
     * Set a language variable (runtime modification)
     */
    public function set(string $key, mixed $value): void
    {
        if (str_contains($key, '.')) {
            $this->setNestedValue($this->userLanguage, $key, $value);
        } else {
            $this->userLanguage[$key] = $value;
        }
    }

    /**
     * Get language name for display
     */
    public function getLanguageName(string $code = ''): string
    {
        if (empty($code)) {
            $code = $this->currentLanguage;
        }

        return $this->config->get("localization.languages.{$code}.name", $code);
    }

    /**
     * Get language locale
     */
    public function getLanguageLocale(string $code = ''): string
    {
        if (empty($code)) {
            $code = $this->currentLanguage;
        }

        return $this->config->get("localization.languages.{$code}.locale", 'en_US.UTF-8');
    }

    /**
     * Find language file in library or vendor directories
     * @throws BindingResolutionException
     */
    private function findLangFile(string $langCode, string $filename = 'main.php'): ?string
    {
        if (preg_match('/^[a-z0-9_-]+$/i', $langCode) !== 1 || preg_match('/^[a-z0-9_-]+\.php$/i', $filename) !== 1) {
            return null;
        }

        $libraryFile = $this->libraryLangDir . '/' . $langCode . '/' . $filename;
        if (files()->isFile($libraryFile)) {
            return $libraryFile;
        }

        $vendorFile = $this->vendorLangDir . '/' . $langCode . '/' . $filename;
        if (files()->isFile($vendorFile)) {
            return $vendorFile;
        }

        return null;
    }

    /**
     * Load source language (fallback)
     */
    private function loadSourceLanguage(): void
    {
        $sourceFile = $this->findLangFile('source');
        if ($sourceFile) {
            $lang = [];
            require $sourceFile;
            $this->sourceLanguage = $lang;
        }
    }

    /**
     * Load user language
     */
    private function loadUserLanguage(string $userLang): void
    {
        $userFile = $this->findLangFile($userLang);
        if ($userFile) {
            $lang = [];
            require $userFile;
            $this->userLanguage = $lang;
        } else {
            // Fall back to default language if user language doesn't exist
            $defaultFile = $this->findLangFile($this->config->get('localization.default_lang', 'source'));
            if ($defaultFile) {
                $lang = [];
                require $defaultFile;
                $this->userLanguage = $lang;
            }
        }

        // Merge with source language as fallback
        $this->userLanguage = array_replace_recursive($this->sourceLanguage, $this->userLanguage);
    }

    /**
     * Get nested value using dot notation
     */
    private function getNestedValue(array $array, string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $array;

        foreach ($keys as $k) {
            if (!\is_array($value) || !\array_key_exists($k, $value)) {
                return $default;
            }
            $value = $value[$k];
        }

        return $value;
    }

    /**
     * Set nested value using dot notation
     */
    private function setNestedValue(array &$array, string $key, mixed $value): void
    {
        $keys = explode('.', $key);
        $target = &$array;

        foreach ($keys as $k) {
            if (!isset($target[$k]) || !\is_array($target[$k])) {
                $target[$k] = [];
            }
            $target = &$target[$k];
        }

        $target = $value;
    }
}

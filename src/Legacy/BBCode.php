<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Legacy;

/**
 * Class BBCode
 * @package TorrentPier\Legacy
 */
class BBCode
{
    /** @var array Replacements for some code elements */
    public array $tpl = [];

    /** @var array Replacements for smilies */
    public array $smilies = [];

    /** @var array Tidy preprocessor configuration */
    public array $tidy_cfg = [
        'drop-empty-paras' => false,
        'fix-uri' => false,
        'force-output' => true,
        'hide-comments' => true,
        'join-classes' => false,
        'join-styles' => false,
        'merge-divs' => false,
        'newline' => 'LF',
        'output-xhtml' => true,
        'preserve-entities' => true,
        'quiet' => true,
        'quote-ampersand' => false,
        'show-body-only' => true,
        'show-errors' => false,
        'show-warnings' => false,
        'wrap' => 0,
    ];

    /** @var array Define some elements as block-processed */
    public array $block_tags = [
        'align',
        'br',
        'clear',
        'hr',
        'list',
        'pre',
        'quote',
        'spoiler',
    ];

    public $preg = [];
    public $str = [];
    public $preg_search = [];
    public $preg_repl = [];
    public $str_search = [];
    public $str_repl = [];

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->tpl = $this->getBBCodeTpl();

        $this->init_replacements();
    }

    /**
     * Get BBCode template replacements
     */
    private function getBBCodeTpl(): array
    {
        $bbcode_tpl = [];

        // Quote
        $bbcode_tpl['quote_open'] = '<div class="q-wrap"><div class="q">';
        $bbcode_tpl['quote_username_open'] = '<div class="q-wrap"><div class="q" head="\\1">';
        $bbcode_tpl['quote_close'] = '</div></div>';

        // Code
        $bbcode_tpl['code_open'] = '<div class="c-wrap"><div class="c-body">';
        $bbcode_tpl['code_close'] = '</div></div>';

        // Spoiler
        $bbcode_tpl['spoiler_open'] = '<div class="sp-wrap"><div class="sp-body">';
        $bbcode_tpl['spoiler_title_open'] = '<div class="sp-wrap"><div class="sp-body" title="\\1"><h3 class="sp-title">\\1</h3>';
        $bbcode_tpl['spoiler_close'] = '</div></div>';

        // Image
        $bbcode_tpl['img'] = '<var class="postImg" title="%s">&#10;</var>';
        $bbcode_tpl['img_aligned'] = '<var class="postImg postImgAligned img-%s" title="%s">&#10;</var>';

        // HR
        $bbcode_tpl['hr'] = '<span class="post-hr">-</span>';

        // Box
        $bbcode_tpl['box_open'] = '<div class="post-box-default"><div class="post-box">';
        $bbcode_tpl['box_open_color'] = '<div class="post-box-default"><div class="post-box" style="border-color: $1; background-color: $2;">';
        $bbcode_tpl['box_open_color_single'] = '<div class="post-box-default"><div class="post-box" style="border-color: $1;">';
        $bbcode_tpl['box_close'] = '</div></div>';

        return $bbcode_tpl;
    }

    /**
     * Clean up test from trailing spaces and more
     */
    public static function clean_up(string $text): string
    {
        $text = trim($text);
        $text = str_replace("\r", '', $text);
        $text = preg_replace('#[ \t]+$#m', '', $text);

        return preg_replace('#\n{3,}#', "\n\n", $text);
    }

    /**
     * Convert bbcodes to html. Text must be prepared with htmlCHR
     */
    public function bbcode2html(string $text): string
    {
        $text = self::clean_up($text);
        $text = $this->parse($text);
        $text = $this->make_clickable($text);
        $text = $this->smilies_pass($text);
        $text = $this->new_line2html($text);

        if (config()->get('forum.tidy_post')) {
            $text = $this->tidy($text);
        }

        return trim($text);
    }

    /**
     * Initialize replacements for elements
     */
    private function init_replacements(): void
    {
        $tpl = $this->tpl;
        $email_exp = '[a-z0-9&\-_.]+?@[\w\-]+\.([\w\-\.]+\.)?[\w]+';

        $this->preg = [
            '#\[quote="(.+?)"\]#isu' => $tpl['quote_username_open'],
            '#\[spoiler="(.+?)"\]#isu' => $tpl['spoiler_title_open'],
            '#\[acronym="(.+?)"\]#isu' => '<span class="post-acronym" title="$1">',
            '#\[list=(a|A|i|I|1)\]#isu' => '<ul type="$1">',
            '#\[\*=(\d+)\]#isu' => '<li value="$1">',
            '#\[pre\](.*?)\[/pre\]#isu' => '<pre class="post-pre">$1</pre>',
            '#\[name=([a-zA-Z0-9_]+?)\]#isu' => '<a name="$1"></a>',
            '#\[url=\#([a-zA-Z0-9_]+?)\](.*?)\[/url\]#isu' => '<a class="postLink-name" href="#$1">$2</a>',
            '#\[color=([\#0-9a-zA-Z]+)\]#isu' => '<span style="color: $1;">',
            '#\[size=([1-2]?[0-9])\]#isu' => '<span style="font-size: $1px; line-height: normal;">',
            '#\[align=(left|right|center|justify)\]#isu' => '<span class="post-align" style="text-align: $1;">',
            '#\[font="([\w\- \']+)"\]#isu' => '<span style="font-family: $1;">',
            '#\[font=([\w\- \']+)\]#isu' => '<span style="font-family: $1;">',
            "#\\[email\\]({$email_exp})\\[/email\\]#isu" => '<a href="mailto:$1">$1</a>',
            '#\\[qpost=([0-9]*)\\]#isu' => '<u class="q-post">$1</u>',
            '#\[box=(?:\s*[\'"])?([\#0-9a-zA-Z]+)(?:[\'"]\s*)?\]#isu' => $tpl['box_open_color_single'],
            '#\[box=(?:\s*[\'"])?([\#0-9a-zA-Z]+)(?:[\'"]\s*)?,\s*[\'"]?([\#0-9a-zA-Z]+)[\'"]?\]#isu' => $tpl['box_open_color'],
        ];

        $this->str = [
            '[quote]' => $tpl['quote_open'],
            '[/quote]' => $tpl['quote_close'],
            '[spoiler]' => $tpl['spoiler_open'],
            '[/spoiler]' => $tpl['spoiler_close'],
            '[/acronym]' => '</span>',
            '[list]' => '<ul>',
            '[*]' => '<li>',
            '[/list]' => '</ul>',
            '[/color]' => '</span>',
            '[/size]' => '</span>',
            '[/align]' => '</span>',
            '[/font]' => '</span>',
            '[tab]' => '&nbsp;&nbsp;&nbsp;&nbsp;',
            '[br]' => "\n\n",
            '[hr]' => $tpl['hr'],
            '[b]' => '<span class="post-b">',
            '[/b]' => '</span>',
            '[u]' => '<span class="post-u">',
            '[/u]' => '</span>',
            '[i]' => '<span class="post-i">',
            '[/i]' => '</span>',
            '[s]' => '<span class="post-s">',
            '[/s]' => '</span>',
            '[sup]' => '<sup><small>',
            '[/sup]' => '</small></sup>',
            '[sub]' => '<sub><small>',
            '[/sub]' => '</small></sub>',
            '[box]' => $tpl['box_open'],
            '[/box]' => $tpl['box_close'],
            '[indent]' => '<div class="post-indent">',
            '[/indent]' => '</div>',
            '[pre]' => '<pre class="post-pre">',
            '[/pre]' => '</pre>',
            '[nfo]' => '<pre class="post-nfo">',
            '[/nfo]' => '</pre>',
            '[del]' => '<span class="post-s">',
            '[/del]' => '</span>',
            '[clear]' => '<div class="clear">&nbsp;</div>',
        ];

        $this->preg_search = array_keys($this->preg);
        $this->preg_repl = array_values($this->preg);
        $this->str_search = array_keys($this->str);
        $this->str_repl = array_values($this->str);
    }

    /**
     * Parse elements in the text
     */
    private function parse(string $text): string
    {
        // Tag parse
        if (!str_contains($text, '[')) {
            return $text;
        }

        // [code]
        $text = preg_replace_callback('#(\s*)\[code\](.+?)\[/code\](\s*)#s', [&$this, 'code_callback'], $text);

        // Escape tags inside titles in [quote="tilte"]
        $text = preg_replace_callback('#(\[(quote|spoiler|acronym)=")(.+?)("\])#isu', [&$this, 'escape_titles_callback'], $text);

        // [url]
        $url_exp = '[\w\#!$%&~/.\-;:=,?@\p{Cyrillic}()\[\]+]+?';

        // URL expression for [url=PARAM] attribute context:
        // Uses balanced bracket matching (\[[^\]]*\]) instead of allowing bare ]
        // to prevent ] inside URLs from being mistaken for the closing ] of [url=...]
        $url_exp_attr = '(?:[\w\#!$%&~/.\-;:=,?@\p{Cyrillic}()+]|\[[^\]\s"\'<>]*\])+';

        // [url]content[/url] — URL as content (terminated by [/url], no bracket ambiguity)
        $text = preg_replace_callback("#\\[url\\]((?:https?://)?{$url_exp})\\[/url\\]#isu", [&$this, 'url_callback'], $text);
        $text = preg_replace_callback("#\\[url\\](www\\.{$url_exp})\\[/url\\]#isu", [&$this, 'url_callback'], $text);

        // [url="PARAM"]text[/url] — quoted URL attribute (brackets safe inside quotes)
        $text = preg_replace_callback('#\[url="([^"]+)"\]([^?\n\t].*?)\[/url\]#isu', [&$this, 'url_callback'], $text);

        // [url=PARAM]text[/url] — unquoted URL attribute (balanced bracket matching)
        $text = preg_replace_callback("#\\[url=((?:https?://)?{$url_exp_attr})\\]([^?\\n\\t].*?)\\[/url\\]#isu", [&$this, 'url_callback'], $text);
        $text = preg_replace_callback("#\\[url=(www\\.{$url_exp_attr})\\]([^?\\n\\t].*?)\\[/url\\]#isu", [&$this, 'url_callback'], $text);

        // Normalize block level tags wrapped with new lines
        $block_tags = implode('|', $this->block_tags);
        $text = str_replace("\n\n[hr]\n\n", '[br][hr][br]', $text);
        $text = preg_replace("#(\\s*)(\\[/?({$block_tags})(.*?)\\])(\\s*)#", '$2', $text);

        // Tag replacements
        $img_exp = '(https?:)?//[^\s\?&;=\#\"\'<>]+?\.(jpg|jpeg|gif|png|bmp|webp|avif)([a-z0-9/?&%;][^\[\]\s\"\'<>]*)?';
        $text = preg_replace_callback("#\\[img\\]({$img_exp})\\[/img\\]#isu", [&$this, 'img_callback'], $text);
        $text = preg_replace_callback("#\\[img=(left|right|center)\\]({$img_exp})\\[/img\\]\\s*#isu", [&$this, 'img_aligned_callback'], $text);
        $text = preg_replace($this->preg_search, $this->preg_repl, $text);
        $text = str_replace($this->str_search, $this->str_repl, $text);

        return $text;
    }

    /**
     * Callback to [code]
     */
    private function code_callback(array $m): string
    {
        $code = trim($m[2]);
        $code = str_replace('  ', '&nbsp; ', $code);
        $code = str_replace('  ', ' &nbsp;', $code);
        $code = str_replace("\t", '&nbsp; ', $code);
        $code = str_replace(['[', ']', ':', ')'], ['&#91;', '&#93;', '&#58;', '&#41;'], $code);

        return $this->tpl['code_open'] . $code . $this->tpl['code_close'];
    }

    /**
     * Callback to [url]
     */
    private function url_callback(array $m): string
    {
        $url = trim($m[1]);
        $url_name = isset($m[2]) ? trim($m[2]) : $url;
        $url_parse = parse_url($url);

        if ($url_parse === false || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return htmlspecialchars($url_name, ENT_QUOTES, 'UTF-8');
        }

        // Reject dangerous URI schemes (javascript:, data:, vbscript:, etc.)
        if (isset($url_parse['scheme']) && !\in_array(strtolower($url_parse['scheme']), ['http', 'https'], true)) {
            return htmlspecialchars($url_name, ENT_QUOTES, 'UTF-8');
        }

        if (!isset($url_parse['scheme']) && isset($url_parse['path'])) {
            if (!preg_match('/^([a-zA-Z0-9_\-\.]+\.php)(\?[^#]*)?$/', $url_parse['path'])) {
                $url = 'http://' . $url;
            }
        }

        return $this->nofollow_url($url, $url_name);
    }

    private function img_callback(array $m): string
    {
        $url = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        return \sprintf($this->tpl['img'], $url);
    }

    private function img_aligned_callback(array $m): string
    {
        $align = strtolower($m[1]);
        $url = htmlspecialchars($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        return \sprintf($this->tpl['img_aligned'], $align, $url);
    }

    /**
     * Callback to escape titles in block elements
     */
    private function escape_titles_callback(array $m): string
    {
        $title = mb_substr($m[3], 0, 250, 'UTF-8');
        $title = str_replace(['[', ']', ':', ')', '"'], ['&#91;', '&#93;', '&#58;', '&#41;', '&#34;'], $title);
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        return $m[1] . $title . $m[4];
    }

    /**
     * Callback to make text clickable
     */
    private function make_clickable(string $text): string
    {
        $url_regexp = "#
			(?<![\"'=])
			\\b
			(
				https?://[\\w\\#!$%&~/.\\-;:=,?@\\p{Cyrillic}()\\[\\]+]+
			)
			(?![\"']|\\[/url|\\[/img|</a)
			(?=\\s|[\\)<!]|,\\s)
		#xiu";

        // pad it with a space so we can match things at the start of the 1st line.
        $ret = " {$text} ";

        // hide passkey
        $ret = $this->hidePasskey($ret);

        // matches an "xxxx://yyyy" URL at the start of a line, or after a space.
        $ret = preg_replace_callback($url_regexp, [&$this, 'make_url_clickable_callback'], $ret);

        // Remove our padding..
        $ret = substr(substr($ret, 0, -1), 1);

        return $ret;
    }

    /**
     * Callback to make URL clickable
     */
    private function make_url_clickable_callback(array $m): string
    {
        $max_len = 70;
        $href = $m[1];
        $name = (mb_strlen($href, DEFAULT_CHARSET) > $max_len) ? mb_substr($href, 0, $max_len - 19) . '...' . mb_substr($href, -16) : $href;

        return $this->nofollow_url($href, $name);
    }

    /**
     * Replace smilies to images in text
     */
    private function smilies_pass(string $text): string
    {
        $this->smilies = datastore()->get('smile_replacements');

        if (!empty($this->smilies)) {
            if (\defined('IN_ADMIN')) {
                foreach ($this->smilies['repl'] as &$smile) {
                    $smile = preg_replace('/src="([^"]+)"/', 'src="./../$1"', $smile);
                }
                unset($smile);
            }

            /** @noinspection NestedPositiveIfStatementsInspection */
            if ($parsed_text = preg_replace($this->smilies['orig'], $this->smilies['repl'], $text)) {
                return $parsed_text;
            }
        }

        return $text;
    }

    /**
     * Replace text new line to html
     */
    private function new_line2html(string $text): string
    {
        $text = preg_replace('#\n{2,}#', '<span class="post-br"><br /></span>', $text);

        return str_replace("\n", '<br />', $text);
    }

    /**
     * Prepare post text with tidy preprocessor
     */
    private function tidy(string $text): string
    {
        return tidy_repair_string($text, $this->tidy_cfg, 'utf8');
    }

    /**
     * Nofollow links handling
     */
    private function nofollow_url(string $href, string $name): string
    {
        $href = str_replace(['"', "'", '<', '>'], ['&quot;', '&#039;', '&lt;', '&gt;'], $href);

        if (\in_array(parse_url($href, PHP_URL_HOST), config()->get('forum.nofollow.allowed_url')) || config()->get('forum.nofollow.disabled')) {
            $link = "<a href=\"{$href}\" class=\"postLink\">{$name}</a>";
        } else {
            $link = "<a href=\"{$href}\" class=\"postLink\" rel=\"nofollow\">{$name}</a>";
        }

        return $link;
    }

    /**
     * Prepare message for database storage
     */
    public function prepareMessage(string $message): string
    {
        $message = self::clean_up($message);

        return htmlCHR($message, false, ENT_NOQUOTES);
    }

    /**
     * Convert BBCode to HTML with censoring
     */
    public function toHtml(string $text): string
    {
        $text = censor()->censorString($text);

        return $this->bbcode2html($text);
    }

    /**
     * Get parsed post HTML (with caching support)
     *
     * @param array $postrow Post data with post_id, post_text, and optionally post_html
     */
    public function getParsedPost(array $postrow): string
    {
        if (config()->get('forum.use_posts_cache') && !empty($postrow['post_html'])) {
            return $postrow['post_html'];
        }

        $message = $this->toHtml((string)($postrow['post_text'] ?? ''));

        if (config()->get('forum.use_posts_cache')) {
            DB()->shutdown['post_html'][] = [
                'post_id' => (int)$postrow['post_id'],
                'post_html' => (string)$message,
            ];
        }

        return $message;
    }

    /**
     * Hide passkey in URLs
     */
    private function hidePasskey(string $str): string
    {
        $passkeyKey = (string)config()->get('tracker.passkey_key');
        if ($passkeyKey === '') {
            return $str;
        }

        return preg_replace(
            '#([?&]|&amp;)' . preg_quote($passkeyKey, '#') . '=[a-zA-Z0-9]{' . BT_AUTH_KEY_LENGTH . '}#',
            '$1' . $passkeyKey . '=passkey',
            $str,
        );
    }
}

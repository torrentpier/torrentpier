<?php

/**
 * Mock config() for BBCode tests (same shim as BBCodeUrlTest).
 */

namespace TorrentPier\Legacy {
    if (!\function_exists('TorrentPier\Legacy\config')) {
        function config()
        {
            return new class {
                public function get(string $key)
                {
                    return match ($key) {
                        'forum.nofollow.allowed_url' => [],
                        'forum.nofollow.disabled' => true,
                        'forum.tidy_post' => false,
                        default => null,
                    };
                }
            };
        }
    }
}

namespace {
    use TorrentPier\Legacy\BBCode;

    /**
     * Regression tests for stored XSS via [acronym="..."] title attribute.
     */
    describe('BBCode [acronym=...] title escaping', function () {
        function parseAcronym(string $text): string
        {
            $bbcode = new BBCode;
            $reflection = new ReflectionMethod($bbcode, 'parse');

            return $reflection->invoke($bbcode, $text);
        }

        function acronymAttributes(string $rendered): array
        {
            $doc = new DOMDocument;
            // wrap to make the fragment a valid HTML doc
            $ok = @$doc->loadHTML('<!doctype html><html><body>' . $rendered . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
            expect($ok)->toBeTrue();

            $span = $doc->getElementsByTagName('span')->item(0);
            expect($span)->not->toBeNull();

            $attrs = [];
            foreach ($span->attributes as $a) {
                $attrs[$a->nodeName] = $a->nodeValue;
            }

            return $attrs;
        }

        it('parses benign acronym correctly', function () {
            $result = parseAcronym('[acronym="HTML"]Hyper Text Markup Language[/acronym]');
            $attrs = acronymAttributes($result);

            expect($attrs)->toHaveKey('class', 'post-acronym')
                ->and($attrs)->toHaveKey('title', 'HTML')
                ->and(array_keys($attrs))->toEqualCanonicalizing(['class', 'title']);
        });

        it('rejects onmouseover attribute injection', function () {
            $result = parseAcronym('[acronym="x" onmouseover="alert(1)"]hover[/acronym]');
            $attrs = acronymAttributes($result);

            expect(array_keys($attrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($attrs)->not->toHaveKey('onmouseover');
        });

        it('rejects autofocus + onfocus attribute injection', function () {
            $result = parseAcronym('[acronym="" autofocus onfocus="alert(1)" "]y[/acronym]');
            $attrs = acronymAttributes($result);

            expect(array_keys($attrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($attrs)->not->toHaveKey('autofocus')
                ->and($attrs)->not->toHaveKey('onfocus');
        });

        it('rejects apostrophe-based injection', function () {
            $result = parseAcronym("[acronym=\"' onmouseover='alert(1)\"]y[/acronym]");
            $attrs = acronymAttributes($result);

            expect(array_keys($attrs))->toEqualCanonicalizing(['class', 'title']);
        });

        it('rejects inline style injection', function () {
            $result = parseAcronym('[acronym="x" style="position:fixed;inset:0;background:red" "]click[/acronym]');
            $attrs = acronymAttributes($result);

            expect(array_keys($attrs))->toEqualCanonicalizing(['class', 'title']);
        });

        it('rejects uppercase [ACRONYM], [QUOTE], and [SPOILER] attribute injection', function () {
            $acronymAttrs = acronymAttributes(parseAcronym('[ACRONYM="x" onmouseover="alert(1)"]hover[/ACRONYM]'));
            expect(array_keys($acronymAttrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($acronymAttrs)->not->toHaveKey('onmouseover');

            $doc = new DOMDocument;
            $quoteHtml = parseAcronym('[QUOTE="x" onmouseover="alert(1)"]body[/QUOTE]');
            @$doc->loadHTML('<!doctype html><html><body>' . $quoteHtml . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
            $divs = $doc->getElementsByTagName('div');
            $quoteDiv = $divs->item(1);
            $quoteAttrs = [];
            foreach ($quoteDiv->attributes as $a) {
                $quoteAttrs[$a->nodeName] = $a->nodeValue;
            }
            expect(array_keys($quoteAttrs))->toEqualCanonicalizing(['class', 'head'])
                ->and($quoteAttrs)->not->toHaveKey('onmouseover');

            $doc2 = new DOMDocument;
            $spoilerHtml = parseAcronym('[SPOILER="x" onmouseover="alert(1)"]body[/SPOILER]');
            @$doc2->loadHTML('<!doctype html><html><body>' . $spoilerHtml . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
            $spoilerDiv = $doc2->getElementsByTagName('div')->item(1);
            $spoilerAttrs = [];
            foreach ($spoilerDiv->attributes as $a) {
                $spoilerAttrs[$a->nodeName] = $a->nodeValue;
            }
            expect(array_keys($spoilerAttrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($spoilerAttrs)->not->toHaveKey('onmouseover');
        });

        it('rejects multiline title breakout across acronym, quote, and spoiler', function () {
            $acronymAttrs = acronymAttributes(parseAcronym("[acronym=\"x\"\nonmouseover=\"alert(1)\"]hover[/acronym]"));
            expect(array_keys($acronymAttrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($acronymAttrs)->not->toHaveKey('onmouseover');

            $doc = new DOMDocument;
            $spoilerHtml = parseAcronym("[spoiler=\"line1\n\" onmouseover=\"alert(1)\"]body[/spoiler]");
            @$doc->loadHTML('<!doctype html><html><body>' . $spoilerHtml . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
            $spoilerDiv = $doc->getElementsByTagName('div')->item(1);
            $spoilerAttrs = [];
            foreach ($spoilerDiv->attributes as $a) {
                $spoilerAttrs[$a->nodeName] = $a->nodeValue;
            }
            expect(array_keys($spoilerAttrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($spoilerAttrs)->not->toHaveKey('onmouseover');
        });

        it('does not double-encode &, :, and quotes in rendered title', function () {
            $attrs = acronymAttributes(parseAcronym('[acronym="A & B: "test""]x[/acronym]'));
            expect($attrs['title'])->toBe('A & B: "test"');

            $preEscaped = acronymAttributes(parseAcronym('[acronym="A &amp; B: "test""]x[/acronym]'));
            expect($preEscaped['title'])->toBe('A & B: "test"');

            $utf8Title = str_repeat('Ж', 260);
            $utf8Rendered = parseAcronym('[acronym="' . $utf8Title . '"]x[/acronym]');
            expect(preg_match('/title="([^"]+)"/', $utf8Rendered, $m))->toBe(1)
                ->and(mb_check_encoding($m[1], 'UTF-8'))->toBeTrue()
                ->and(mb_strlen($m[1], 'UTF-8'))->toBe(250);
        });
    });
}

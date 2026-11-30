<?php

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

    describe('BBCode [img] escaping', function () {
        function parseImg(string $text): string
        {
            $bbcode = new BBCode;
            $reflection = new ReflectionMethod($bbcode, 'parse');

            return $reflection->invoke($bbcode, $text);
        }

        function imgVarAttributes(string $rendered): ?array
        {
            $doc = new DOMDocument;
            $ok = @$doc->loadHTML('<!doctype html><html><body>' . $rendered . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
            expect($ok)->toBeTrue();

            $var = $doc->getElementsByTagName('var')->item(0);
            if ($var === null) {
                return null;
            }

            $attrs = [];
            foreach ($var->attributes as $a) {
                $attrs[$a->nodeName] = $a->nodeValue;
            }

            return $attrs;
        }

        it('parses benign [img] URLs', function () {
            $attrs = imgVarAttributes(parseImg('[img]https://example.com/pic.jpg[/img]'));

            expect($attrs)->toBeArray()
                ->and(array_keys($attrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($attrs['class'])->toBe('postImg')
                ->and($attrs['title'])->toBe('https://example.com/pic.jpg');
        });

        it('parses [img] with query string, protocol-relative URL, and /thumb suffix', function () {
            $queryAttrs = imgVarAttributes(parseImg('[img]https://example.com/pic.png?w=800&h=600[/img]'));
            $preEscapedAttrs = imgVarAttributes(parseImg('[img]https://example.com/pic.png?w=800&amp;h=600[/img]'));
            $protoRelAttrs = imgVarAttributes(parseImg('[img]//cdn.example.com/img.webp[/img]'));
            $thumbAttrs = imgVarAttributes(parseImg('[img]https://example.com/pic.jpg/thumb[/img]'));

            expect($queryAttrs['title'])->toBe('https://example.com/pic.png?w=800&h=600')
                ->and($preEscapedAttrs['title'])->toBe('https://example.com/pic.png?w=800&h=600')
                ->and($protoRelAttrs['title'])->toBe('//cdn.example.com/img.webp')
                ->and($thumbAttrs['title'])->toBe('https://example.com/pic.jpg/thumb');
        });

        it('parses [img=left|right|center] and normalizes alignment case', function () {
            foreach (['left', 'right', 'center', 'LEFT', 'Right', 'CENTER'] as $align) {
                $attrs = imgVarAttributes(parseImg("[img={$align}]https://example.com/a.avif[/img]"));

                expect($attrs)->toBeArray()
                    ->and(array_keys($attrs))->toEqualCanonicalizing(['class', 'title'])
                    ->and($attrs['class'])->toBe('postImg postImgAligned img-' . strtolower($align))
                    ->and($attrs['title'])->toBe('https://example.com/a.avif');
            }
        });

        it('rejects double-quote attribute breakout in [img] and [img=left]', function () {
            $payloads = [
                '[img]https://example.com/a.jpg?x=" onmouseover="alert(1)[/img]',
                '[img]https://example.com/a.jpg"onmouseover="alert(1)[/img]',
                '[img=left]https://example.com/a.jpg?x=" onmouseover="alert(1)[/img]',
                '[img=right]https://example.com/a.jpg/x"autofocus onfocus="alert(1)[/img]',
            ];

            foreach ($payloads as $payload) {
                expect(imgVarAttributes(parseImg($payload)))->toBeNull();
            }
        });

        it('rejects single-quote, whitespace, and newline breakouts in [img]', function () {
            $payloads = [
                "[img]https://example.com/a.jpg?x=' onmouseover='alert(1)[/img]",
                '[img]https://example.com/a.jpg?x=1 onmouseover=alert(1)[/img]',
                "[img]https://example.com/a.jpg?x=1\nonmouseover=alert(1)[/img]",
                "[img=center]https://example.com/a.jpg?x=1\r\nonmouseover=alert(1)[/img]",
                '[img]https://example.com/a.jpg?x=<script>alert(1)</script>[/img]',
            ];

            foreach ($payloads as $payload) {
                expect(imgVarAttributes(parseImg($payload)))->toBeNull();
            }
        });

        it('never allows injected DOM attributes with entity-encoded quotes in [img]', function () {
            $result = parseImg('[img]https://example.com/a.jpg?x=&quot;onmouseover=&quot;alert(1)[/img]');
            $attrs = imgVarAttributes($result);

            expect($attrs)->toBeArray()
                ->and(array_keys($attrs))->toEqualCanonicalizing(['class', 'title'])
                ->and($attrs)->not->toHaveKey('onmouseover');
        });
    });
}

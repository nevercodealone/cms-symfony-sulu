<?php

declare(strict_types=1);

namespace App\Tests\Unit\Html;

use App\Html\NoopenerLinkRewriter;
use PHPUnit\Framework\TestCase;

class NoopenerLinkRewriterTest extends TestCase
{
    /**
     * @dataProvider provideLinks
     */
    public function test_linksThatOpenANewTabGetNoopener(string $html, string $expected): void
    {
        $this->assertSame($expected, (new NoopenerLinkRewriter())->rewrite($html));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideLinks(): array
    {
        return [
            'no rel' => [
                '<p><a href="https://example.org" target="_blank">x</a></p>',
                '<p><a href="https://example.org" target="_blank" rel="noopener">x</a></p>',
            ],
            'rel without noopener keeps its values' => [
                '<a href="https://example.org" class="title" target="_blank" rel="nofollow">x</a>',
                '<a href="https://example.org" class="title" target="_blank" rel="nofollow noopener">x</a>',
            ],
            'rel before target' => [
                '<a rel="nofollow" target="_blank" href="https://example.org">x</a>',
                '<a rel="nofollow noopener" target="_blank" href="https://example.org">x</a>',
            ],
            'single quotes and line breaks' => [
                "<a href='https://example.org'\n   target='_blank'>x</a>",
                "<a href='https://example.org'\n   target='_blank' rel=\"noopener\">x</a>",
            ],
            'noopener already set' => [
                '<a href="https://example.org" target="_blank" rel="noopener">x</a>',
                '<a href="https://example.org" target="_blank" rel="noopener">x</a>',
            ],
            'noreferrer implies noopener' => [
                '<a href="https://example.org" target="_blank" rel="nofollow noreferrer">x</a>',
                '<a href="https://example.org" target="_blank" rel="nofollow noreferrer">x</a>',
            ],
            'same tab is left alone' => [
                '<a href="https://example.org">x</a><a href="/de" target="_self">y</a>',
                '<a href="https://example.org">x</a><a href="/de" target="_self">y</a>',
            ],
            'other tags are left alone' => [
                '<area target="_blank" href="/a"><abbr title="target=&quot;_blank&quot;">t</abbr>',
                '<area target="_blank" href="/a"><abbr title="target=&quot;_blank&quot;">t</abbr>',
            ],
        ];
    }
}

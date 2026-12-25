<?php

declare(strict_types=1);

namespace App\Html;

/**
 * Adds rel="noopener" to every link that opens a new tab, so the opened page
 * gets no handle on ours. Covers template links and links from editor content.
 */
final class NoopenerLinkRewriter
{
    private const ANCHOR = '/<a\s[^>]*>/i';
    private const NEW_TAB = '/\starget\s*=\s*(["\'])_blank\1/i';
    private const REL = '/(\srel\s*=\s*)(["\'])(.*?)\2/is';

    public function rewrite(string $html): string
    {
        if (false === \stripos($html, '_blank')) {
            return $html;
        }

        return \preg_replace_callback(self::ANCHOR, $this->rewriteAnchor(...), $html) ?? $html;
    }

    /**
     * @param array<int, string> $match
     */
    private function rewriteAnchor(array $match): string
    {
        $tag = $match[0];

        if (1 !== \preg_match(self::NEW_TAB, $tag)) {
            return $tag;
        }

        if (1 !== \preg_match(self::REL, $tag, $rel)) {
            return \substr($tag, 0, -1) . ' rel="noopener">';
        }

        $values = \preg_split('/\s+/', \strtolower(\trim($rel[3])), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        if (\in_array('noopener', $values, true) || \in_array('noreferrer', $values, true)) {
            return $tag;
        }

        $value = \trim($rel[3] . ' noopener');

        return \str_replace($rel[0], $rel[1] . $rel[2] . $value . $rel[2], $tag);
    }
}

<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/** Plain text from element props, which may hold HTML or a non-text dynamic value. */
final class Text
{
    /** Block-level tags and <br> separate words: they become a space before tags are stripped. */
    private const BLOCK_TAG = '#<(?:br|/?(?:p|div|li|ul|ol|h[1-6]|tr|td|th|blockquote|section|article|figcaption))\b[^>]*>#i';

    /** @param int $max cut length in characters, with an ellipsis; 0 = no limit */
    public static function plain(mixed $value, int $max = 0): string
    {
        // A dynamic source can resolve to an array or object; that is no text, not "Array".
        if (!is_scalar($value)) {
            return '';
        }

        // Invalid UTF-8 would make every /u regex below return null and lose the whole text.
        $html = (string) preg_replace(self::BLOCK_TAG, ' ', mb_scrub((string) $value, 'UTF-8'));

        // Strip, decode, strip again: escaped markup (&lt;b&gt;) must not come back as a tag.
        $text = self::stripTags(html_entity_decode(self::stripTags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($max > 0 && mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }

        return $text;
    }

    /** strip_tags only when there is a tag: a bare "<" ("Promo <10%") would cut the rest. */
    private static function stripTags(string $text): string
    {
        return preg_match('#<[a-z/!?]#i', $text) ? strip_tags($text) : $text;
    }
}

<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

/**
 * Parses opening hours typed one group per line into schema.org OpeningHoursSpecification nodes.
 *
 *   Mo-Fr 09:00-18:00         weekdays
 *   Sa 09:00-12:00, 14:00-17:00 two intervals on one day
 *   Mo,We,Fr 08:00-12:00      a list of days
 *   Sa 22:00-03:00            closes after midnight (Google: one spec, closes < opens)
 *   Su closed                 closed all day (Google: opens = closes = 00:00)
 *   Mo-Su 24h                 open all day (Google: 00:00 to 23:59)
 *
 * Day codes are the schema.org openingHours ones (Mo Tu We Th Fr Sa Su). A line that does not
 * parse is dropped, the others are kept: one typo must not erase a whole week.
 */
final class OpeningHours
{
    private const DAYS = [
        'Mo' => 'Monday',
        'Tu' => 'Tuesday',
        'We' => 'Wednesday',
        'Th' => 'Thursday',
        'Fr' => 'Friday',
        'Sa' => 'Saturday',
        'Su' => 'Sunday',
    ];

    private const TIME = '([01]?\d|2[0-3]):([0-5]\d)';

    /** @return list<array{'@type': string, dayOfWeek: list<string>, opens: string, closes: string}> */
    public static function parse(mixed $text): array
    {
        $specs = [];
        $lines = is_scalar($text) ? preg_split('/\R|;/', (string) $text) : [];

        foreach ($lines ?: [] as $line) {
            $line = trim($line);

            // Days, then hours: the hours start at the first digit or at "closed".
            if (!preg_match('/^([A-Za-z][A-Za-z,\-\s]*?)\s*(\d.*|closed)$/i', $line, $m) || ($days = self::days($m[1])) === null) {
                continue;
            }

            foreach (self::intervals(strtolower(trim($m[2]))) ?? [] as [$opens, $closes]) {
                $specs[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $days, 'opens' => $opens, 'closes' => $closes];
            }
        }

        return $specs;
    }

    /**
     * "Mo-Fr", "Mo,We,Fr", "Mo-Fr,Su" → full day names in week order; null when any part is unknown.
     *
     * @return ?list<string>
     */
    private static function days(string $text): ?array
    {
        $codes = array_keys(self::DAYS);
        $picked = [];

        foreach (explode(',', str_replace(' ', '', $text)) as $part) {
            $range = explode('-', ucfirst(strtolower($part)));
            $range = array_map(static fn(string $d): string => ucfirst(strtolower($d)), $range);
            $from = array_search($range[0], $codes, true);
            $to = array_search($range[count($range) - 1], $codes, true);

            if (count($range) > 2 || $from === false || $to === false) {
                return null;
            }

            // A wrapping range such as Sa-Mo covers Sa, Su, Mo.
            for ($i = $from, $n = 0; $n < 7; $i = ($i + 1) % 7, $n++) {
                $picked[$i] = true;

                if ($i === $to) {
                    break;
                }
            }
        }

        ksort($picked);

        return array_map(static fn(int $i): string => self::DAYS[$codes[$i]], array_keys($picked));
    }

    /** @return ?list<array{string, string}> */
    private static function intervals(string $text): ?array
    {
        if ($text === 'closed') {
            return [['00:00', '00:00']];
        }

        if ($text === '24h') {
            return [['00:00', '23:59']];
        }

        $intervals = [];

        foreach (explode(',', $text) as $part) {
            if (!preg_match('/^' . self::TIME . '\s*-\s*' . self::TIME . '$/', trim($part), $m)) {
                return null;
            }

            $opens = sprintf('%02d:%s', $m[1], $m[2]);
            $closes = sprintf('%02d:%s', $m[3], $m[4]);

            if ($opens === $closes) {
                return null; // reads as "closed"; ambiguous when typed as hours
            }

            $intervals[] = [$opens, $closes];
        }

        return $intervals;
    }
}

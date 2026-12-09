<?php

namespace App\Support;

/**
 * English (pinyin) spelling of a Chinese name, e.g. "刘玉玲" => "Liu Yu Ling".
 * Names without Chinese characters return null (nothing to convert).
 */
class EnglishName
{
    public static function hasChinese(?string $text): bool
    {
        return $text !== null && $text !== '' && (bool) preg_match('/\p{Han}/u', $text);
    }

    public static function from(?string $name): ?string
    {
        $name = trim((string) $name);
        if (! self::hasChinese($name) || ! class_exists(\Transliterator::class)) {
            return null;
        }

        static $tr = null;
        if ($tr === null) {
            $tr = \Transliterator::create('Han-Latin; Latin-ASCII') ?: false;
        }
        if (! $tr) {
            return null;
        }

        $latin = $tr->transliterate($name);
        if (! is_string($latin) || $latin === '') {
            return null;
        }
        $latin = str_replace(['·', '•', '・'], ' ', $latin);
        $latin = trim((string) preg_replace('/\s+/u', ' ', $latin));
        if ($latin === '') {
            return null;
        }

        // Title-case only the words that came from Chinese; keep words typed in English as they were.
        $words = [];
        foreach (explode(' ', $latin) as $w) {
            $words[] = ($w !== '' && $w === mb_strtolower($w)) ? mb_convert_case($w, MB_CASE_TITLE, 'UTF-8') : $w;
        }

        return implode(' ', $words);
    }
}

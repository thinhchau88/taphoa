<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Normalizer;

/**
 * Produces the accent-free, lower-case form of Vietnamese text that is stored
 * in `search_name` columns, so "Sữa đặc Ông Thọ" can be found by "sua dac ong tho".
 */
final class TextFolder
{
    public static function fold(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }

        $text = mb_strtolower($text, 'UTF-8');

        // "đ" is a separate letter, not a decomposable accent.
        $text = str_replace('đ', 'd', $text);

        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $text : $decomposed) ?? $text;

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}

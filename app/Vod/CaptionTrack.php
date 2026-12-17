<?php

namespace App\Vod;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CaptionTrack
{
    public static function available(string $version): Builder
    {
        return DB::table('caption_tracks')->where('version_id', $version)
            ->whereNotNull('reviewed_at')->whereNotNull('rights_ref')->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('rights_until')->orWhere('rights_until', '>', now()));
    }

    public static function normalize(string $content): ?string
    {
        if (! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
            return null;
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $content = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content;
        $blocks = preg_split('/\n(?:[ \t]*\n)+/', trim($content, "\n")) ?: [];
        $header = array_shift($blocks) ?? '';
        if (! preg_match('/^WEBVTT(?:[ \t][^\n]*)?$/D', $header) || str_contains($header, '-->')) {
            return null;
        }

        $lastStart = -1;
        $timestamp = '(?:[0-9]{2,}:)?[0-5][0-9]:[0-5][0-9]\.[0-9]{3}';
        foreach ($blocks as $block) {
            $lines = explode("\n", $block);
            $first = array_shift($lines);
            if (preg_match('/^NOTE(?:[ \t]|$)/', $first)) {
                continue;
            }
            if ($lastStart < 0 && in_array($first, ['STYLE', 'REGION'], true) && ! str_contains($block, '-->')) {
                continue;
            }
            $timing = str_contains($first, '-->') ? $first : (array_shift($lines) ?? '');
            if (! preg_match("/^($timestamp)[ \t]+-->[ \t]+($timestamp)(?:[ \t]+[^\n]*)?$/D", $timing, $times)
                || trim(implode("\n", $lines)) === '') {
                return null;
            }
            $start = self::seconds($times[1]);
            if ($start < $lastStart || self::seconds($times[2]) <= $start) {
                return null;
            }
            $lastStart = $start;
        }

        return $lastStart >= 0 ? $content : null;
    }

    private static function seconds(string $timestamp): float
    {
        $seconds = 0.0;
        foreach (explode(':', $timestamp) as $part) {
            $seconds = 60 * $seconds + (float) $part;
        }

        return $seconds;
    }
}

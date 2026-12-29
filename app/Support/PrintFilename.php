<?php

namespace App\Support;

class PrintFilename
{
    /**
     * Build a clean, cross-OS filesystem-safe print title/filename from dynamic parts.
     *
     * @param  array<int, string|int|float|null>  $parts
     */
    public static function make(array $parts, string $fallback = 'Document', int $maxLength = 150): string
    {
        $cleaned = [];

        foreach ($parts as $part) {
            if ($part === null) {
                continue;
            }

            $segment = trim((string) $part);
            if ($segment === '' || strtolower($segment) === 'null') {
                continue;
            }

            // Replace path/filename-unsafe characters and whitespace with single hyphens
            $segment = preg_replace('/[\/\\\\:*?"<>|\s]+/u', '-', $segment) ?? $segment;
            $segment = preg_replace('/-+/', '-', $segment) ?? $segment;
            $segment = trim($segment, '-_. ');

            if ($segment !== '') {
                $cleaned[] = $segment;
            }
        }

        if (empty($cleaned)) {
            return $fallback;
        }

        $filename = implode('_', $cleaned);

        if (mb_strlen($filename) > $maxLength) {
            $filename = rtrim(mb_substr($filename, 0, $maxLength), '-_');
        }

        return $filename !== '' ? $filename : $fallback;
    }
}

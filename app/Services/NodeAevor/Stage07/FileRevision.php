<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage07;

/** Bounded UTF-8 editor policy; the daemon remains the filesystem authority. */
final class FileRevision
{
    public const MAX_BYTES = 4194304;

    public static function path(string $path): bool
    {
        if ($path === '' || strlen($path) > 4096 || $path[0] !== '/' || str_ends_with($path, '/')
            || preg_match('/[\x00-\x1f\x7f%\\\\]/', $path)) return false;
        foreach (explode('/', substr($path, 1)) as $part) {
            if ($part === '' || $part === '.' || $part === '..') return false;
        }
        return true;
    }

    public static function text(string $content, int $limit = self::MAX_BYTES): bool
    {
        return strlen($content) <= min($limit, self::MAX_BYTES) && !str_contains($content, "\0") && preg_match('//u', $content) === 1;
    }

    public static function findLine(string $content, string $query): ?int
    {
        if (!self::text($content,65536) || trim($query)==='' || strlen($query)>480) return null;
        foreach (explode("\n",$content) as $index=>$line) {
            if (function_exists('mb_stripos') ? mb_stripos($line,trim($query),0,'UTF-8') !== false : stripos($line,trim($query)) !== false) return $index+1;
        }
        return null;
    }

    public static function digest(string $content): string { return hash('sha256', $content); }

    public static function matches(string $expected, string $actual): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $expected) === 1 && hash_equals($expected, self::digest($actual));
    }
}

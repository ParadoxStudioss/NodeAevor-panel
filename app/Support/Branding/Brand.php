<?php

namespace Pterodactyl\Support\Branding;

/** A public, versioned projection only. Never expose the underlying settings bag. */
final class Brand
{
    public const VERSION = 1;
    private const PREFIX = '/nodeaevor/branding/';

    public static function resolve(array $published, mixed $legacyName = null, ?string $assetDirectory = null): array
    {
        if (($published['version'] ?? null) !== self::VERSION) {
            $published = [];
        }
        $fallback = self::text($legacyName, 100) ?: 'NodeAevor';
        if ($fallback === 'Pterodactyl') {
            $fallback = 'NodeAevor';
        }
        $name = self::text($published['name'] ?? null, 100) ?: $fallback;
        $accent = self::color($published['accent'] ?? null, '#5484EA');
        $canvas = self::color($published['canvas'] ?? null, '#111318');
        // Keep the dark workspace readable even with a malformed or excessively light choice.
        if (self::contrast($canvas, '#F1F5F9') < 7 || self::contrast($canvas, '#9CA8B8') < 4.5) {
            $canvas = '#111318';
        }
        $onAccent = self::contrast($accent, '#111318') >= self::contrast($accent, '#FFFFFF') ? '#111318' : '#FFFFFF';
        if (self::contrast($accent, $onAccent) < 4.5) {
            $accent = '#5484EA';
            $onAccent = '#111318';
        }
        $lightCanvas = self::color($published['light_canvas'] ?? null, '#F6F7F9');
        if (self::contrast($lightCanvas,'#182230') < 7 || self::contrast($lightCanvas,'#526174') < 4.5) $lightCanvas='#F6F7F9';
        $lightAccent = self::color($published['light_accent'] ?? null, '#2459B9');
        $lightOnAccent = self::contrast($lightAccent,'#182230') >= self::contrast($lightAccent,'#FFFFFF') ? '#182230' : '#FFFFFF';
        if (self::contrast($lightAccent,$lightOnAccent)<4.5) { $lightAccent='#2459B9'; $lightOnAccent='#FFFFFF'; }
        return [
            'version' => self::VERSION,
            'name' => $name,
            'title' => self::text($published['title'] ?? null, 100) ?: $name,
            'logoDark' => self::asset($published['logo_dark'] ?? null, $assetDirectory, 'mark.svg'),
            'logoLight' => self::asset($published['logo_light'] ?? null, $assetDirectory, 'mark-light.svg'),
            'favicon' => self::asset($published['favicon'] ?? null, $assetDirectory, 'mark-32.png'),
            'appIcon' => self::asset($published['app_icon'] ?? null, $assetDirectory, 'mark-512.png'),
            'accent' => $accent,
            'onAccent' => $onAccent,
            'canvas' => $canvas,
            'lightCanvas' => $lightCanvas, 'lightAccent' => $lightAccent, 'lightOnAccent' => $lightOnAccent,
            'statusTitle' => self::text($published['status_title'] ?? null,100) ?: $name.' status',
            'statusMessage' => self::text($published['status_message'] ?? null,300) ?: '',
            'emailAccountSubject' => self::mailText($published['email_account_subject'] ?? null,120),
            'emailAccountLine' => self::mailText($published['email_account_line'] ?? null,300),
            'emailInstallSubject' => self::mailText($published['email_install_subject'] ?? null,120),
            'emailInstallLine' => self::mailText($published['email_install_line'] ?? null,300),
            'loginMessage' => self::text($published['login_message'] ?? null, 300) ?: '',
            'company' => self::text($published['company'] ?? null, 100) ?: $name,
            'footer' => self::text($published['footer'] ?? null, 160) ?: '',
            'supportUrl' => self::url($published['support_url'] ?? null),
            'legalUrl' => self::url($published['legal_url'] ?? null),
            'emailName' => self::text($published['email_name'] ?? null, 100) ?: $name,
        ];
    }

    /** Draft projection is opt-in by the trusted caller, never by URL/query parameter. */
    public static function preview(array $published, array $draft, mixed $legacyName = null, ?string $assetDirectory = null): array
    {
        return self::resolve(array_replace($published, $draft, ['version' => self::VERSION]), $legacyName, $assetDirectory);
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value) || !preg_match('//u', $value) || preg_match('/[\x00-\x1f\x7f<>]/u', $value)) {
            return null;
        }
        $value = trim($value);
        return $value !== '' && strlen($value) <= $max ? $value : null;
    }

    // Restrict customizable mail lines to plain Unicode prose; no Markdown links or active markup.
    public static function mailText(mixed $value,int $max): ?string
    {
        $text=self::text($value,$max);
        return $text !== null && preg_match('/\A[\pL\pN .,!?;:\x{2019}\x{2013}\x{2014}()]+\z/u',$text) ? $text : null;
    }

    private static function color(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/\A#[0-9a-f]{6}\z/i', $value) ? strtoupper($value) : $fallback;
    }

    private static function url(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 1024 || preg_match('/[\x00-\x20\x7f\\\\]/', $value) || !filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($value);
        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $value : null;
    }

    private static function asset(mixed $value, ?string $directory, string $fallback): string
    {
        // Only operator-installed, content-addressed PNGs. No remote URL, SVG upload or arbitrary file lookup.
        if ($directory !== null && is_string($value) && preg_match('/\A([0-9a-f]{64})\.png\z/', $value, $match)) {
            $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $value;
            if (is_file($path) && !is_link($path) && filesize($path) <= 2097152 && hash_file('sha256', $path) === $match[1]) {
                $image = @getimagesize($path);
                if ($image && $image[2] === IMAGETYPE_PNG && $image[0] >= 16 && $image[1] >= 16 && $image[0] <= 1024 && $image[1] <= 1024) {
                    return '/nodeaevor/brand-assets/' . $value;
                }
            }
        }
        return self::PREFIX . $fallback;
    }

    public static function contrast(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $rgb = array_map(static function (string $part): float {
                $n = hexdec($part) / 255;
                return $n <= 0.04045 ? $n / 12.92 : (($n + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));
            return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
        };
        $x = $lum($a); $y = $lum($b);
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    public static function current(): array
    {
        return app('nodeaevor.brand.public');
    }
}

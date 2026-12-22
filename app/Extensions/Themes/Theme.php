<?php

namespace Pterodactyl\Extensions\Themes;

class Theme
{
    public function js($path): string
    {
        return sprintf('<script src="%s"></script>' . PHP_EOL, htmlspecialchars($this->getUrl($path), ENT_QUOTES, 'UTF-8'));
    }

    public function css($path): string
    {
        return sprintf('<link media="all" type="text/css" rel="stylesheet" href="%s"/>' . PHP_EOL, htmlspecialchars($this->getUrl($path), ENT_QUOTES, 'UTF-8'));
    }

    protected function getUrl($path): string
    {
        $relative = ltrim($path, '/');
        $url = str_starts_with($relative, 'vendor/')
            ? '/nodeaevor/admin-libs/' . substr($relative, strlen('vendor/'))
            : '/themes/pterodactyl/' . $relative;

        if (str_contains($url, '{cache-version}')) {
            $file = public_path(explode('?', ltrim($url, '/'), 2)[0]);
            $version = is_file($file) ? (string) filemtime($file) : '1';

            return str_replace('{cache-version}', $version, $url);
        }

        return $url;
    }
}

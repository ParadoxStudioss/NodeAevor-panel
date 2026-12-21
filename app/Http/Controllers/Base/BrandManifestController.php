<?php

namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Support\Branding\Brand;

class BrandManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $brand = Brand::current();
        return response()->json([
            'name' => $brand['title'],
            'short_name' => $brand['name'],
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => $brand['canvas'],
            'theme_color' => $brand['accent'],
            'icons' => [['src' => $brand['appIcon'], 'sizes' => 'any', 'type' => 'image/png']],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-store']);
    }
}

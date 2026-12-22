<?php

namespace Pterodactyl\Http\ViewComposers;

use Illuminate\View\View;
use Pterodactyl\Support\Branding\Brand;
use Pterodactyl\Services\Helpers\AssetHashService;

class AssetComposer
{
    /**
     * AssetComposer constructor.
     */
    public function __construct(private AssetHashService $assetHashService)
    {
    }

    /**
     * Provide access to the asset service in the views.
     */
    public function compose(View $view): void
    {
        // Public status and error templates can render without private shell or database settings.
        if (str_starts_with($view->name(), 'errors.') || in_array($view->name(), ['nodeaevor.status', 'nodeaevor.status-subscription'], true)) {
            return;
        }
        $view->with('asset', $this->assetHashService);
        $brand = Brand::current();
        $view->with('nodeaevorBrand', $brand);
        $view->with('siteConfiguration', [
            'name' => $brand['name'],
            'brand' => $brand,
            'communications' => (bool)config('nodeaevor.stage13.enabled',false),
            'publicStatusLink' => (bool)config('nodeaevor.stage15.enabled',false) && (bool)config('nodeaevor.stage15.shell_link',false),
            'locale' => config('app.locale') ?? 'en',
            'recaptcha' => [
                'enabled' => config('recaptcha.enabled', false),
                'siteKey' => config('recaptcha.website_key') ?? '',
            ],
        ]);
    }
}

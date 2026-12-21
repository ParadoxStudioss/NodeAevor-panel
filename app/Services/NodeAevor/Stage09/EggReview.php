<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class EggReview
{
    /** Validate without executing scripts or interpreting variables as code. */
    public static function inspect(mixed $egg): array
    {
        if (!is_array($egg) || !in_array($egg['meta']['version'] ?? null, ['PTDL_v1', 'PTDL_v2'], true)) throw new \InvalidArgumentException('Unsupported egg format.');
        $images = $egg['docker_images'] ?? $egg['images'] ?? (isset($egg['image']) ? [$egg['image']] : []);
        if (!is_array($images) || count($images) < 1 || count($images) > 64) throw new \InvalidArgumentException('An egg must define 1–64 images.');
        foreach ($images as $image) {
            if (!is_string($image) || !ProvisioningPolicy::image($image)) throw new \InvalidArgumentException('Invalid Docker image reference.');
        }
        $script = $egg['scripts']['installation'] ?? [];
        if (!is_array($script)) throw new \InvalidArgumentException('Invalid installation script definition.');
        if (isset($script['container']) && (!is_string($script['container']) || !ProvisioningPolicy::image($script['container']))) throw new \InvalidArgumentException('Invalid installation image.');
        foreach (['script' => 524288, 'entrypoint' => 255] as $key => $limit) {
            if (isset($script[$key]) && (!is_string($script[$key]) || strlen($script[$key]) > $limit || str_contains($script[$key], "\0"))) throw new \InvalidArgumentException('Invalid installation script field.');
        }
        $vars = $egg['variables'] ?? [];
        if (!is_array($vars) || !array_is_list($vars) || count($vars) > 256) throw new \InvalidArgumentException('Invalid variable list.');
        $seen = [];
        foreach ($vars as $var) {
            if (!is_array($var) || !is_string($var['env_variable'] ?? null) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,191}\z/', $var['env_variable']) || isset($seen[strtoupper($var['env_variable'])])) throw new \InvalidArgumentException('Invalid or duplicate environment variable.');
            $key=strtoupper($var['env_variable']);
            if(in_array($key,['SERVER_MEMORY','SERVER_IP','SERVER_PORT','ENV','HOME','USER','STARTUP','SERVER_UUID','UUID'],true))throw new \InvalidArgumentException('Reserved environment variable.');
            $seen[$key] = true;
        }
        return ['format' => $egg['meta']['version'], 'images' => array_values($images), 'variable_names' => array_keys($seen), 'script_present' => !empty($script['script'])];
    }
}

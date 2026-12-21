<?php

declare(strict_types=1);

namespace Pterodactyl\Services\NodeAevor\Stage08;

use InvalidArgumentException;

/** A structural preview restricted to the currently authorized server. */
final class ScopedWorkflowPreview
{
    public static function compile(string $json, string $server, callable $can): array
    {
        $definition = WorkflowDefinition::fromJson($json);
        foreach ($definition->exportPrivate()['nodes'] as $node) {
            if (isset($node['config']['server']) && $node['config']['server'] !== $server) {
                throw new InvalidArgumentException('All server references must match the current server.');
            }
        }
        $plan = $definition->dryRun();
        foreach ($plan['steps'] as &$step) {
            $permission = $step['required_stock_permission'];
            $step['permission_preview'] = $permission !== null ? ($can($permission) ? 'allowed' : 'denied') : ($step['kind'] === 'delay' ? 'not_required' : 'policy_required');
        }
        unset($step);
        return $plan;
    }
}

<?php

declare(strict_types=1);

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Stage08\ScopedWorkflowPreview;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkflowPreviewController
{
    public function __invoke(Request $request, Server $server, \Pterodactyl\Services\NodeAevor\Stage08\WorkflowExecutor $executor): JsonResponse
    {
        $actor = $request->user();
        if (!$actor->can(Permission::ACTION_SCHEDULE_READ, $server)) {
            throw new AuthorizationException();
        }
        // Never log a definition, or persist it in activity metadata. Preview has no effects.
        try {
            $definition = \Pterodactyl\Services\NodeAevor\Stage08\WorkflowDefinition::fromJson($request->getContent());
            $plan = $definition->dryRun();
            try { $executor->authorize($server,$actor,$definition); $plan['admission_preview']='allowed'; }
            catch (\InvalidArgumentException) { $plan['admission_preview']='denied'; }
            foreach($plan['steps'] as &$step){$step['permission_preview']=$step['kind']==='delay'?'not_required':$plan['admission_preview'];}unset($step);
            // No private config is returned, even for an unauthorized target.
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }
        return new JsonResponse($plan, 200, ['Cache-Control' => 'private, no-store']);
    }
}

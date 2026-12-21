<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Pterodactyl\Models\Egg;
use Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate;
final class ReviewMinecraftEgg extends Command {
    protected $signature='nodeaevor:minecraft-egg {egg : Exact egg ID}';
    protected $description='Inspect an egg for the operator-reviewed Minecraft registry without changing it';
    public function handle():int{
        $egg=Egg::query()->findOrFail((int)$this->argument('egg'));
        $this->line(json_encode(['id'=>$egg->id,'egg_digest'=>ReviewedTemplate::digest($egg),'images'=>array_values($egg->docker_images??[]),'version_variable_candidates'=>$egg->variables()->where('user_viewable',true)->where('user_editable',true)->pluck('env_variable')->all()],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        $this->warn('Review the actual egg, scripts and publisher policy before configuring its family and Java mapping. This command does not approve an egg.');return 0;
    }
}

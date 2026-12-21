<?php
declare(strict_types=1);
namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Pterodactyl\Models\Egg;
use Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate;
use Pterodactyl\Services\NodeAevor\Stage18\GameProfile;

final class ReviewGameProfile extends Command {
    protected $signature='nodeaevor:game-profile {egg : Exact integer egg ID} {game : Game profile key}';
    protected $description='Print a review candidate for the operator-managed game registry; does not approve or change an egg';
    public function handle():int {
        $id=(string)$this->argument('egg');
        if(!ctype_digit($id)||(int)$id<1){$this->error('Invalid egg ID.');return 1;}
        $egg=Egg::query()->findOrFail((int)$id);
        $digest=ReviewedTemplate::digest($egg);
        $row=['egg_digest'=>$digest,'game'=>(string)$this->argument('game'),'config_files'=>[],'resource_root'=>null];
        if(!GameProfile::normalize($row,$digest)){$this->error('Unsupported game key.');return 1;}
        $this->line(var_export([(int)$id=>$row],true));
        $this->warn('Review the exact egg, installer, startup and intended paths locally. Copy only an approved mapping to config/nodeaevor.php. This command does not approve or activate it.');
        return 0;
    }
}

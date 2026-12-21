<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Pterodactyl\Models\Egg;

/** Evidence of explicitly reviewed imports; no scripts, defaults or credentials are copied. */
final class EggReviewHistory
{
    public static function enabled(): bool { return (bool) config('nodeaevor.stage09.egg_review_history'); }
    public static function record(Egg $egg, int $actor, string $operation, UploadedFile $file): void
    {
        if (!self::enabled()) return;
        if (!in_array($operation,['import','update'],true)) throw new \InvalidArgumentException('Invalid review operation.');
        $digest = hash_file('sha256',$file->getRealPath());
        if ($digest === false) throw new \RuntimeException('Unable to verify imported file.');
        DB::table('nodeaevor_egg_reviews')->insert(['egg_id'=>$egg->id,'actor_id'=>$actor,'operation'=>$operation,'source_digest'=>$digest,'effective_digest'=>ReviewedTemplate::digest($egg),'created_at'=>now()]);
    }
    public static function recent(Egg $egg): array
    {
        return self::enabled() ? DB::table('nodeaevor_egg_reviews')->where('egg_id',$egg->id)->orderByDesc('id')->limit(30)->get()->all() : [];
    }
}

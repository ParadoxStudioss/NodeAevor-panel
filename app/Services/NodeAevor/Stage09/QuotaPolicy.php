<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class QuotaPolicy
{
    public const DIMENSIONS=['servers','memory','disk','cpu'];
    public static function check(array $limits, iterable $current, array $candidate): void
    {
        if (!$limits) return;
        if (array_diff(array_keys($limits),self::DIMENSIONS)) throw new \InvalidArgumentException('Unknown quota dimension.');
        $usage=array_fill_keys(self::DIMENSIONS,0);
        foreach($limits as $key=>$value) if(!is_int($value)||$value<0) throw new \InvalidArgumentException('Invalid quota configuration.');
        foreach((function()use($current,$candidate){yield from $current;yield $candidate;})() as $server){
            $usage['servers']++;
            foreach(['memory','disk','cpu'] as $key){
                if(!isset($limits[$key]))continue;
                $amount=$server[$key]??null;
                // A zero upstream resource limit is unlimited, never free capacity.
                if(!is_int($amount)||$amount<=0||$amount>$limits[$key]-$usage[$key])throw new \InvalidArgumentException('Resource quota exceeded or unlimited resource requested: '.$key);
                $usage[$key]+=$amount;
            }
        }
        if(isset($limits['servers'])&&$usage['servers']>$limits['servers'])throw new \InvalidArgumentException('Server count quota exceeded.');
    }
}

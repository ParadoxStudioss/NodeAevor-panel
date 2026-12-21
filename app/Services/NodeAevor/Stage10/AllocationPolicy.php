<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;

final class AllocationPolicy
{
    /** Bound before expansion; do not allow reversed ranges or implicit coercion. */
    public static function ports(array $specs, int $addresses = 1): array
    {
        if (!$specs || count($specs)>1000 || $addresses<1 || $addresses>128) throw new \InvalidArgumentException('Invalid allocation batch.');
        $ports=[];
        foreach ($specs as $spec) {
            if (!(is_int($spec) || is_string($spec)) || !preg_match('/\A([0-9]{1,5})(?:-([0-9]{1,5}))?\z/', (string)$spec,$m)) throw new \InvalidArgumentException('Invalid port specification.');
            $a=(int)$m[1];$b=isset($m[2])?(int)$m[2]:$a;
            if ($a<1025 || $b>65535 || $b<$a || $b-$a+1>1000) throw new \InvalidArgumentException('Port range outside allowed bounds.');
            for($i=$a;$i<=$b;$i++) { $ports[$i]=$i;if(count($ports)*$addresses>16384) throw new \InvalidArgumentException('Allocation batch exceeds 16384 entries.'); }
        }
        sort($ports,SORT_NUMERIC);return array_values($ports);
    }
}

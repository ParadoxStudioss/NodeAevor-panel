<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** Signed metadata only: no URL fetching, archive extraction, or code loading. */
final class SignedModuleCatalog
{
    public static function inspect(string $bytes,string $signature64,string $publicKey64,?array $bundled=null): array
    {
        $signature=base64_decode($signature64,true);$key=base64_decode($publicKey64,true);
        if($signature===false||$key===false||!ModuleRegistry::verifyCatalog($bytes,$signature,$key))throw new \InvalidArgumentException('Catalog signature or configured public key invalid.');
        $document=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($document)||($document['version']??null)!==1||($document['runtime']??null)!=='nodeaevor-module-v1'||array_diff(array_keys($document),['version','runtime','modules'])||!is_array($document['modules']??null)||!array_is_list($document['modules'])||count($document['modules'])>32)throw new \InvalidArgumentException('Unsupported catalog format or runtime.');
        $defaultRegistry=$bundled===null;$bundled??=ModuleRegistry::catalog();$modules=[];
        foreach($document['modules'] as $entry){
            if(!is_array($entry)||array_diff(array_keys($entry),['id','version','description','requires','capabilities','artifact_sha256'])||!is_string($entry['id']??null)||!preg_match('/\Anodeaevor\.[a-z][a-z0-9-]{1,63}\z/',$entry['id'])||isset($modules[$entry['id']]))throw new \InvalidArgumentException('Invalid or duplicate module identity.');
            $id=$entry['id'];$version=$entry['version']??null;$description=$entry['description']??null;
            if(!is_string($version)||!preg_match('/\A[0-9]{1,5}\.[0-9]{1,5}\.[0-9]{1,5}\z/',$version)||!is_string($description)||strlen($description)>240||!preg_match('//u',$description)||preg_match('/[\x00-\x1f\x7f<>]/u',$description))throw new \InvalidArgumentException('Invalid catalog module metadata.');
            foreach(['requires','capabilities'] as $field){
                $list=$entry[$field]??null;
                if(!is_array($list)||!array_is_list($list)||count($list)>32)throw new \InvalidArgumentException('Invalid catalog list.');
                foreach($list as $item)if(!is_string($item)||!preg_match('/\A[a-z][a-z0-9_.-]{1,79}\z/',$item))throw new \InvalidArgumentException('Invalid catalog capability or dependency.');
                if(count(array_unique($list))!==count($list))throw new \InvalidArgumentException('Duplicate catalog list item.');
            }
            $artifact=$entry['artifact_sha256']??null;
            if($artifact!==null&&(!is_string($artifact)||!preg_match('/\A[a-f0-9]{64}\z/',$artifact)))throw new \InvalidArgumentException('Invalid artifact checksum.');
            $local=$defaultRegistry?ModuleRegistry::release($id,$version):($bundled[$id]??null);
            $modules[$id]=['version'=>$version,'description'=>$description,'requires'=>$entry['requires'],'capabilities'=>$entry['capabilities'],'artifact_sha256'=>$artifact,'matches_bundled'=>$local!==null&&($local['artifact_sha256']??null)===$artifact&&($local['version']??null)===$version&&($local['requires']??null)===$entry['requires']&&($local['capabilities']??null)===$entry['capabilities']];
        }
        // Metadata is intentionally not an authority for runtime capabilities or enabled state.
        return ['digest'=>hash('sha256',$bytes),'key_fingerprint'=>hash('sha256',$key),'modules'=>$modules];
    }
}

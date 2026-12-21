<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Pterodactyl\Support\Branding\Brand;

final class BrandDocument
{
    private const TEXT = ['name'=>100,'title'=>100,'login_message'=>300,'company'=>100,'footer'=>160,'email_name'=>100,'status_title'=>100,'status_message'=>300,'email_account_subject'=>120,'email_account_line'=>300,'email_install_subject'=>120,'email_install_line'=>300];
    private const ASSETS = ['logo_dark'=>'logoDark','logo_light'=>'logoLight','favicon'=>'favicon','app_icon'=>'appIcon'];
    public static function normalize(mixed $document, ?string $directory = null): array
    {
        $allowed = array_merge(['version','accent','canvas','light_canvas','light_accent','support_url','legal_url'],array_keys(self::TEXT),array_keys(self::ASSETS));
        if (!is_array($document) || ($document['version'] ?? 1) !== 1 || array_diff(array_keys($document),$allowed)) throw new \InvalidArgumentException('Unknown or unsupported branding field.');
        $out = ['version'=>1];
        foreach (self::TEXT as $key=>$max) {
            if (!array_key_exists($key,$document) || $document[$key] === null || $document[$key] === '') continue;
            $v=$document[$key];
            if (!is_string($v) || strlen($v)>$max || !preg_match('//u',$v) || preg_match('/[\x00-\x1f\x7f<>]/u',$v)) throw new \InvalidArgumentException('Invalid text field: '.$key);
            if (str_starts_with($key,'email_') && $key!=='email_name' && Brand::mailText($v,$max)===null) throw new \InvalidArgumentException('Mail copy must be plain prose: '.$key);
            $out[$key]=trim($v);
        }
        foreach (['accent','canvas','light_canvas','light_accent'] as $key) {
            if (!isset($document[$key])) continue;
            if (!is_string($document[$key]) || !preg_match('/\A#[0-9a-f]{6}\z/i',$document[$key])) throw new \InvalidArgumentException('Invalid color: '.$key);
            $out[$key]=strtoupper($document[$key]);
        }
        foreach (['support_url'=>'supportUrl','legal_url'=>'legalUrl'] as $key=>$projected) {
            if (!isset($document[$key]) || $document[$key] === '') continue;
            $v=$document[$key];
            if (Brand::resolve(['version'=>1,$key=>$v])[$projected] !== $v || !is_string($v)) throw new \InvalidArgumentException('Only absolute HTTPS links without credentials are allowed.');
            $out[$key]=$v;
        }
        $resolved=Brand::resolve($out,null,$directory);
        if (isset($out['canvas']) && $resolved['canvas'] !== $out['canvas']) throw new \InvalidArgumentException('Background does not meet the dark-theme contrast requirement.');
        foreach (['light_canvas'=>'lightCanvas','light_accent'=>'lightAccent','accent'=>'accent'] as $key=>$projected) if(isset($out[$key]) && $out[$key]!==$resolved[$projected]) throw new \InvalidArgumentException('Color does not meet contrast requirements: '.$key);
        foreach (self::ASSETS as $key=>$projected) {
            if (!isset($document[$key]) || $document[$key] === '') continue;
            $v=$document[$key];
            if (!is_string($v) || !preg_match('/\A[0-9a-f]{64}\.png\z/',$v) || Brand::resolve(['version'=>1,$key=>$v],null,$directory)[$projected] !== '/nodeaevor/brand-assets/'.$v) throw new \InvalidArgumentException('Asset is not a verified operator-installed PNG: '.$key);
            $out[$key]=$v;
        }
        return $out;
    }
}

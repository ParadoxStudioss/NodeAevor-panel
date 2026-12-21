<?php

namespace Pterodactyl\Services\NodeAevor;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Operator-configured OAuth/OIDC only. No account data may choose an outbound endpoint. */
final class ExternalProviders
{
    public const NAMES = ['discord','google','oidc'];

    private static function httpsEndpoint(mixed $value): bool
    {
        if (!is_string($value) || strlen($value)>2048 || filter_var($value,FILTER_VALIDATE_URL)===false) { return false; }
        $parts=parse_url($value);
        return ($parts['scheme']??null)==='https' && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['fragment']) && !isset($parts['query']);
    }

    public function config(string $name): ?array
    {
        if (!in_array($name,self::NAMES,true) || !config('nodeaevor.account.external_identities') || !IdentityChallenges::origin()) { return null; }
        $settings=config('nodeaevor.identities.'.$name,[]);
        if (!is_array($settings) || empty($settings['enabled']) || !is_string($settings['client_id']??null)
            || !preg_match('/\A[\x21-\x7e]{1,255}\z/D',$settings['client_id']) || !is_string($settings['secret_encrypted']??null) || $settings['secret_encrypted']==='') { return null; }
        $fixed=match($name) {
            'discord'=>['issuer'=>'https://discord.com','authorize'=>'https://discord.com/oauth2/authorize','token'=>'https://discord.com/api/v10/oauth2/token','authorization_info'=>'https://discord.com/api/v10/oauth2/@me','scope'=>'identify'],
            'google'=>['issuer'=>'https://accounts.google.com','authorize'=>'https://accounts.google.com/o/oauth2/v2/auth','token'=>'https://oauth2.googleapis.com/token','jwks'=>'https://www.googleapis.com/oauth2/v3/certs','scope'=>'openid'],
            default=>['issuer'=>$settings['issuer']??null,'authorize'=>$settings['authorize']??null,'token'=>$settings['token']??null,'jwks'=>$settings['jwks']??null,'scope'=>'openid'],
        };
        foreach ($fixed as $key=>$value) { if ($key!=='scope' && !self::httpsEndpoint($value)) { return null; } }
        $provider=$fixed+['name'=>$name,'client_id'=>$settings['client_id'],'secret_encrypted'=>$settings['secret_encrypted'],
            'redirect_uri'=>IdentityChallenges::origin().'/auth/identity/'.$name.'/callback',
            'basic_auth'=>$name==='oidc' && ($settings['basic_auth']??true)];
        // Changing issuer, relying client, redirect or endpoints invalidates pending and stored identities.
        $stamp=$provider; unset($stamp['secret_encrypted']);
        $provider['stamp']=hash('sha256',json_encode($stamp,JSON_THROW_ON_ERROR));
        return $provider;
    }

    public function available(): array
    {
        return array_values(array_filter(self::NAMES,fn($name)=>$this->config($name)!==null));
    }

    public function requireConfig(string $name): array
    {
        return $this->config($name) ?? throw new AccessDeniedHttpException('Identity provider unavailable.');
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');
    }

    public function newProof(array $provider): array
    {
        return ['verifier'=>self::base64url(random_bytes(32)),'nonce'=>self::base64url(random_bytes(32)),'provider_stamp'=>$provider['stamp']];
    }

    public function authorizeUrl(array $provider,array $proof,string $state): string
    {
        $query=['response_type'=>'code','client_id'=>$provider['client_id'],'redirect_uri'=>$provider['redirect_uri'],'scope'=>$provider['scope'],
            'state'=>$state,'code_challenge'=>self::base64url(hash('sha256',$proof['verifier'],true)),'code_challenge_method'=>'S256'];
        if ($provider['name']!=='discord') { $query['nonce']=$proof['nonce']; }
        return $provider['authorize'].'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects'=>false,'verify'=>true]);
    }

    private function json(\Illuminate\Http\Client\Response $response): array
    {
        if (!$response->successful() || strlen($response->body())>262144) { throw new AccessDeniedHttpException('Identity proof refused.'); }
        $data=json_decode($response->body(),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($data)) { throw new AccessDeniedHttpException('Identity proof refused.'); }
        return $data;
    }

    /** Verified, client-bound, issuer-scoped identity digest. Never returns email or provider claims. */
    public function verify(array $provider,array $proof,string $code): string
    {
        if (!hash_equals($provider['stamp'],$proof['provider_stamp']??'') || strlen($code)<1 || strlen($code)>4096) { throw new AccessDeniedHttpException('Identity proof refused.'); }
        try {
            $secret=Crypt::decryptString($provider['secret_encrypted']);
            if ($secret==='' || strlen($secret)>4096) { throw new AccessDeniedHttpException('Identity proof refused.'); }
            $request=$this->http()->asForm();
            $form=['grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$provider['redirect_uri'],'code_verifier'=>$proof['verifier']];
            if ($provider['basic_auth']) { $request=$request->withBasicAuth($provider['client_id'],$secret); }
            else { $form['client_id']=$provider['client_id']; $form['client_secret']=$secret; }
            $token=$this->json($request->post($provider['token'],$form));
            if ($provider['name']==='discord') {
                // OAuth-only provider: verify authorization belongs to this application and identify scope.
                if (strcasecmp((string)($token['token_type']??''),'Bearer')!==0 || !is_string($token['access_token']??null) || strlen($token['access_token'])>8192) { throw new AccessDeniedHttpException('Identity proof refused.'); }
                $identity=$this->json($this->http()->withToken($token['access_token'])->get($provider['authorization_info']));
                if (($identity['application']['id']??null)!==$provider['client_id'] || !is_array($identity['scopes']??null) || !in_array('identify',$identity['scopes'],true)
                    || !is_string($identity['user']['id']??null) || !preg_match('/\A[0-9]{1,20}\z/D',$identity['user']['id'])) { throw new AccessDeniedHttpException('Identity proof refused.'); }
                $subject=$identity['user']['id'];
            } else {
                if (!is_string($token['id_token']??null) || strlen($token['id_token'])>16384) { throw new AccessDeniedHttpException('Identity proof refused.'); }
                $jwks=$this->json($this->http()->get($provider['jwks']));
                $subject=self::verifiedSubject($token['id_token'],$jwks,$provider,$proof['nonce']);
            }
            return hash('sha256',json_encode([$provider['name'],$provider['issuer'],$provider['client_id'],$subject],JSON_THROW_ON_ERROR));
        } catch (\Throwable) {
            // Avoid provider errors or token-bearing request traces in logs/responses.
            throw new AccessDeniedHttpException('Identity proof refused.');
        }
    }

    /** RS256 only; algorithm, keys, issuer, audience, nonce and times are independently constrained. */
    public static function verifiedSubject(string $jwt,array $jwks,array $provider,string $nonce): string
    {
        try {
            if (!isset($jwks['keys']) || !is_array($jwks['keys']) || count($jwks['keys'])>50) { throw new \RuntimeException(); }
            $keys=[]; $seen=[];
            foreach ($jwks['keys'] as $key) {
                if (!is_array($key) || ($key['kty']??null)!=='RSA' || ($key['alg']??'RS256')!=='RS256' || ($key['use']??'sig')!=='sig') { continue; }
                $kid=$key['kid']??null;
                if (!is_string($kid) || $kid==='' || isset($seen[$kid]) || strlen($kid)>255) { throw new \RuntimeException(); }
                $seen[$kid]=true; $key['alg']='RS256'; $keys[]=$key;
            }
            if (!$keys) { throw new \RuntimeException(); }
            $claims=JWT::decode($jwt,JWK::parseKeySet(['keys'=>$keys],'RS256'));
            $issuer=$claims->iss??null;
            if ($issuer!==$provider['issuer'] && !($provider['name']==='google' && $issuer==='accounts.google.com')) { throw new \RuntimeException(); }
            $aud=$claims->aud??null; $audiences=is_string($aud)?[$aud]:$aud;
            if (!is_array($audiences) || !$audiences || !in_array($provider['client_id'],$audiences,true)
                || (count($audiences)>1 && ($claims->azp??null)!==$provider['client_id'])
                || (isset($claims->azp) && $claims->azp!==$provider['client_id'])) { throw new \RuntimeException(); }
            if (!is_string($claims->nonce??null) || !hash_equals($nonce,$claims->nonce) || !is_int($claims->exp??null) || !is_int($claims->iat??null)
                || $claims->exp<=time() || $claims->iat>time()+60 || $claims->iat<time()-600 || $claims->exp<=$claims->iat
                || !is_string($claims->sub??null) || !preg_match('/\A[\x21-\x7e]{1,255}\z/D',$claims->sub)) { throw new \RuntimeException(); }
            return $claims->sub;
        } catch (\Throwable) { throw new AccessDeniedHttpException('Identity proof refused.'); }
    }
}

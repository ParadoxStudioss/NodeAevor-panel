<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\{ExternalIdentities,ExternalProviders,IdentityChallenges,SessionRegistry};
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ExternalIdentityTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private function fixture(): array
    {
        config(['app.url'=>'https://panel.example.test','session.secure'=>true,'nodeaevor.sessions.enabled'=>true,'nodeaevor.account.external_identities'=>true,
            'nodeaevor.identities.google'=>['enabled'=>true,'client_id'=>'fixture-client','secret_encrypted'=>Crypt::encryptString('fixture-secret')]]);
        $provider=app(ExternalProviders::class)->requireConfig('google');
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        $details=openssl_pkey_get_details($key);
        $b64=fn($value)=>rtrim(strtr(base64_encode($value),'+/','-_'),'=');
        $jwks=['keys'=>[['kty'=>'RSA','kid'=>'fixture','alg'=>'RS256','use'=>'sig','n'=>$b64($details['rsa']['n']),'e'=>$b64($details['rsa']['e'])]]];
        $claims=['iss'=>$provider['issuer'],'aud'=>$provider['client_id'],'nonce'=>'fixture-nonce','sub'=>'fixture-subject','iat'=>time(),'exp'=>time()+300,'email'=>'untrusted@example.test','admin'=>true];
        return [$provider,$key,$jwks,$claims];
    }

    private function refused(callable $fn): void
    {
        try { $fn(); $this->fail('Invalid proof accepted.'); } catch (AccessDeniedHttpException) { $this->addToAssertionCount(1); }
    }

    private function browser(): Request
    {
        $r=Request::create('https://panel.example.test','POST');
        $s=new Store('fixture',new ArraySessionHandler(120));$s->start();$r->setLaravelSession($s);return $r;
    }

    public function testSignedClaimsRejectWrongIssuerAudienceNonceAndExpiredToken(): void
    {
        [$provider,$key,$jwks,$claims]=$this->fixture();
        $sign=fn($data)=>JWT::encode($data,$key,'RS256','fixture');
        $this->assertSame('fixture-subject',ExternalProviders::verifiedSubject($sign($claims),$jwks,$provider,'fixture-nonce'));
        foreach ([['iss'=>'https://wrong.example.test'],['aud'=>'another-client'],['nonce'=>'wrong'],['exp'=>time()-1],['iat'=>time()+600],['aud'=>['fixture-client','other'],'azp'=>'other']] as $change) {
            $this->refused(fn()=> ExternalProviders::verifiedSubject($sign(array_replace($claims,$change)),$jwks,$provider,'fixture-nonce'));
        }
        $this->refused(fn()=> ExternalProviders::verifiedSubject(JWT::encode($claims,str_repeat('x',32),'HS256','fixture'),$jwks,$provider,'fixture-nonce'));
    }

    public function testCallbackProofIsSingleUseAndNeverCreatesOrPromotesAccount(): void
    {
        [$provider,$key,$jwks,$claims]=$this->fixture();
        $identities=app(ExternalIdentities::class);$sessions=app(SessionRegistry::class);
        $user=User::factory()->create(['use_totp'=>true,'root_admin'=>false]);
        $other=User::factory()->create(['use_totp'=>true,'root_admin'=>false]);
        $browser=$this->browser();$sessions->register($browser,$user);
        $url=$identities->start($browser,'google',$user);
        parse_str(parse_url($url,PHP_URL_QUERY),$query);
        $this->assertSame('S256',$query['code_challenge_method']);
        $this->assertSame($provider['redirect_uri'],$query['redirect_uri']);
        $claims['nonce']=$query['nonce'];
        $jwt=JWT::encode($claims,$key,'RS256','fixture');
        Http::preventStrayRequests();
        Http::fake([$provider['token']=>Http::response(['id_token'=>$jwt]),$provider['jwks']=>Http::response($jwks)]);
        $this->refused(fn()=> $identities->proof($this->browser(),'google',$user,$query['state'],'fixture-code'));
        [$settings,$hash]=$identities->proof($browser,'google',$user,$query['state'],'fixture-code');
        Http::assertSent(function ($request) use ($query,$provider) {
            if ($request->url()!==$provider['token']) return false;
            $verifier=$request['code_verifier'];
            return is_string($verifier)&&rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=')===$query['code_challenge'] && $request['client_secret']==='fixture-secret';
        });
        $this->refused(fn()=> $identities->proof($browser,'google',$user,$query['state'],'fixture-code'));
        $this->refused(fn()=> $identities->loginDetails($settings,$hash));
        $identities->link($browser,$user,$settings,$hash);
        $details=$identities->loginDetails($settings,$hash);
        $this->assertSame($user->id,$details['user_id']);
        $this->assertArrayHasKey('nodeaevor_external_id',$details);
        $this->assertFalse($user->fresh()->root_admin);
        $this->assertFalse($other->fresh()->root_admin);
        $this->assertSame(1,DB::table('nodeaevor_external_identities')->count());
        $this->assertStringNotContainsString('fixture-subject',json_encode($identities->listing($user)));
        $identities->revoke($browser,$user,$details['nodeaevor_external_id'],'password');
        $this->refused(fn()=> $identities->loginDetails($settings,$hash));
    }
}

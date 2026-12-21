<?php
namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Stage15\{PublicStatus,Subscriptions,StatusPolicy};

final class PublicStatusController extends Controller {
    public function __construct(private PublicStatus $status,private Subscriptions $subscriptions){}
    public static function headers(Response $response,bool $embed=false):Response {
        $response->headers->set('Cache-Control','no-store, private, max-age=0');$response->headers->set('Pragma','no-cache');$response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('Content-Security-Policy',"default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors ".($embed?'https:':"'none'"));
        $response->headers->set('X-Content-Type-Options','nosniff');if(!$embed)$response->headers->set('X-Frame-Options','DENY');return $response;
    }
    public static function unavailable(bool $json=false,int $code=503):Response {
        $message=$code===429?'Too many requests. Try again later.':($code===404?'Not found.':'Status information is currently unavailable.');
        return self::headers($json?response()->json(['status'=>'unknown','message'=>$message],$code):response($message,$code,['Content-Type'=>'text/plain; charset=UTF-8']));
    }
    private function safe():?array {
        $v=$this->status->read(time());if($v)$v['subscriptions']=$v['subscriptions']&&Subscriptions::configured();return $v;
    }
    public function index():Response {
        try{$v=$this->safe();return self::headers(response()->view('nodeaevor.status',['status'=>$v,'embed'=>false,'incident'=>null,'preview'=>false],$v?200:503));}catch(\Throwable){return self::unavailable();}
    }
    public function embed():Response {
        if(!config('nodeaevor.stage15.embed'))return self::unavailable(false,404);
        try{$v=$this->safe();return self::headers(response()->view('nodeaevor.status',['status'=>$v,'embed'=>true,'incident'=>null,'preview'=>false],$v?200:503),true);}catch(\Throwable){return self::unavailable();}
    }
    public function api(?string $alias=null):Response {
        try{$v=$this->safe();if(!$v)return self::unavailable(true);if($alias!==null){$services=array_values(array_filter($v['services'],fn($s)=>$s['alias']===$alias));if(!$services)return self::unavailable(true,404);$v=['updated_at'=>$v['updated_at'],'served_at'=>$v['served_at'],'stale'=>$v['stale'],'service'=>$services[0],'incidents'=>array_values(array_filter($v['incidents'],fn($i)=>$i['service']===$alias)),'maintenance'=>array_values(array_filter($v['maintenance'],fn($m)=>$m['service']===$alias))];}return self::headers(response()->json($v));}catch(\Throwable){return self::unavailable(true);}
    }
    public function incident(string $alias):Response {
        try{$v=$this->safe();if(!$v)return self::unavailable();$incident=null;foreach($v['incidents'] as $i)if($i['alias']===$alias){$incident=$i;break;}if(!$incident)return self::unavailable(false,404);return self::headers(response()->view('nodeaevor.status',['status'=>$v,'embed'=>false,'incident'=>$incident,'preview'=>false]));}catch(\Throwable){return self::unavailable();}
    }
    private function signupAllowed():bool {try{return (bool)($this->safe()['subscriptions']??false);}catch(\Throwable){return false;}}
    public function subscription():Response {return self::headers(response()->view('nodeaevor.status-subscription',['message'=>null,'allow'=>$this->signupAllowed()]));}
    public function subscribe(Request $request,string $action):Response {
        // These are stateless forms, never use an authenticated session or ambient authority. Confirmation/unsubscribe require unguessable secrets.
        if($action==='request'&&$request->header('Sec-Fetch-Site')==='cross-site')return self::unavailable(false,404);
        try{match($action){'request'=>$this->subscriptions->request($request->input('email')),'confirm'=>$this->subscriptions->confirm($request->input('code')),'unsubscribe'=>$this->subscriptions->unsubscribe($request->input('code'))};
        return self::headers(response()->view('nodeaevor.status-subscription',['message'=>'Request received. If applicable, it will take effect. Check your email for confirmation instructions.','allow'=>$this->signupAllowed()]));}catch(\Throwable){return self::unavailable();}
    }
}

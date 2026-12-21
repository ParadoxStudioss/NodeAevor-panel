<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
use Illuminate\Support\Facades\Http;

/** Fixed provider host and zone; no redirects, retries or arbitrary URL input. */
final class CloudflareDns
{
 public function zone():string {$z=(string)config('nodeaevor.stage10.dns_zone');if(!preg_match('/\A[a-f0-9]{32}\z/',$z))throw new \RuntimeException('Configure a single Cloudflare zone.');return $z;}
 private function request(string $method,string $suffix='',array $data=[]):array {
  $token=(string)config('nodeaevor.stage10.dns_token');if(!config('nodeaevor.stage10.dns')||!preg_match('/\A[A-Za-z0-9_-]{20,200}\z/',$token))throw new \RuntimeException('DNS provider disabled or unconfigured.');
  if($suffix!==''&&!preg_match('/\A\/[a-f0-9]{32}\z/',$suffix))throw new \InvalidArgumentException('Invalid provider record ID.');
  // Deliberately discard the provider error body and exception text (could contain credentials).
  try {$r=Http::withToken($token)->acceptJson()->asJson()->withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(20)->send($method,'https://api.cloudflare.com/client/v4/zones/'.$this->zone().'/dns_records'.$suffix,$method==='GET'?['query'=>$data]:['json'=>$data]);}catch(\Throwable){throw new \RuntimeException('DNS provider transport outcome uncertain.');}
  if(!$r->successful()||$r->json('success')!==true||!is_array($r->json('result')))throw new \RuntimeException('DNS provider did not acknowledge a valid response.');return $r->json();
 }
 public function find(string $name,string $type):array {
  $r=$this->request('GET','',['name'=>$name,'type'=>$type,'per_page'=>100]);$items=$r['result'];$pages=$r['result_info']['total_pages']??null;if(!is_int($pages)||$pages>1||count($items)>100)throw new \RuntimeException('DNS lookup incomplete.');
  foreach($items as $item)if(($item['type']??null)!==$type||strtolower(rtrim((string)($item['name']??''),'.'))!==$name)throw new \RuntimeException('DNS provider returned an out-of-scope record.');return $items;
 }
 public function create(array $record,string $marker):void {$this->request('POST','',$record+['comment'=>$marker]);}
 public function update(string $id,array $record,string $marker):void {$this->request('PATCH','/'.$id,$record+['comment'=>$marker]);}
 public function delete(string $id):void {$this->request('DELETE','/'.$id);}
}

<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Request;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\{Server,Permission};
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\NodeAevor\Stage07\FileRevision;

final class FilePreviewController extends Controller
{
    public function __invoke(Request $request,Server $server,DaemonFileRepository $files):\Illuminate\Http\Response {
        abort_unless($request->user()->can(Permission::ACTION_FILE_READ,$server)&&$request->user()->can(Permission::ACTION_FILE_READ_CONTENT,$server),403);
        $path=$request->query('file');
        abort_unless(is_string($path)&&FileRevision::path($path)&&preg_match('/\.(png|jpe?g|gif|webp)\z/i',$path),422,'Only raster image previews are supported.');
        $data=$files->setServer($server)->getBoundedEditorContent($path,2097152);
        $info=@getimagesizefromstring($data);
        abort_unless($info&&in_array($info['mime'],['image/png','image/jpeg','image/gif','image/webp'],true)&&$info[0]>0&&$info[1]>0&&$info[0]<=4096&&$info[1]<=4096&&$info[0]*$info[1]<=8000000,422,'Unsupported image or dimensions.');
        Activity::event('server:file.read')->property('file',$path)->log();
        return response($data,200,['Content-Type'=>$info['mime'],'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox",'Content-Disposition'=>'attachment; filename="preview"']);
    }
}

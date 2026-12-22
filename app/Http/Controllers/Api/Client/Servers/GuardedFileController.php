<?php

declare(strict_types=1);
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\{Permission,Server,User};
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\NodeAevor\Stage07\{FileRevision,FileHistory};
use Pterodactyl\Services\NodeAevor\Stage17\LiveCutovers;

/** Explicit revision-aware editor. Does not advertise atomic CAS against SFTP or game processes. */
final class GuardedFileController extends Controller
{
    public function __construct(private DaemonFileRepository $files) {}

    private function path(Request $request): string
    {
        $path = $request->query('file');
        abort_unless(is_string($path) && FileRevision::path($path), 422, 'Invalid editor path.');
        return $path;
    }

    private function limit(): int
    {
        return min(FileRevision::MAX_BYTES, max(1, (int) config('pterodactyl.files.max_edit_size', FileRevision::MAX_BYTES)));
    }

    private function read(Server $server, string $path, ?int $limit = null): string
    {
        $limit = min($this->limit(), $limit ?? $this->limit());
        $content = $this->files->setServer($server)->getBoundedEditorContent($path, $limit);
        abort_unless(FileRevision::text($content, $limit), 422, 'Only bounded UTF-8 text files are supported.');
        return $content;
    }

    public function snapshot(Request $request, Server $server): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->can(Permission::ACTION_FILE_READ_CONTENT, $server), 403);
        $path = $this->path($request);
        $content = $this->read($server, $path);
        Activity::event('server:file.read')->property('file', $path)->log();
        return response()->json(['content' => $content, 'revision' => FileRevision::digest($content), 'history_available'=>FileHistory::permitted($server,$request->user())], 200, ['Cache-Control'=>'no-store']);
    }

    /** Search one bounded file; never return content or snippets. */
    public function search(Request $request, Server $server): \Illuminate\Http\JsonResponse
    {
        foreach ([Permission::ACTION_FILE_READ, Permission::ACTION_FILE_READ_CONTENT] as $permission) {
            abort_unless($request->user()->can($permission, $server), 403);
        }
        $path = $this->path($request);
        $v = $request->validate(['query'=>'required|string|max:120']);
        try { $limit = min($this->limit(),65536); $content = $this->files->setServer($server)->getBoundedEditorContent($path,$limit); }
        catch (\Pterodactyl\Exceptions\Http\Server\FileSizeTooLargeException) {
            return response()->json(['line'=>null,'skipped'=>true], 200, ['Cache-Control'=>'no-store']);
        }
        if (!FileRevision::text($content,$limit)) return response()->json(['line'=>null,'skipped'=>true],200,['Cache-Control'=>'no-store']);
        Activity::event('server:file.read')->property('file', $path)->log();
        return response()->json(['line'=>FileRevision::findLine($content,$v['query']),'skipped'=>false],200,['Cache-Control'=>'no-store']);
    }

    public function history(Request $request, Server $server): \Illuminate\Http\JsonResponse
    {
        $path=$this->path($request);
        $result=DB::transaction(function()use($request,$server,$path){
            $fresh=Server::query()->lockForUpdate()->findOrFail($server->id);
            $actor=User::query()->findOrFail($request->user()->id);
            $fresh->validateCurrentState();
            return FileHistory::list($fresh,$actor,$path);
        });
        return response()->json(['versions'=>$result],200,['Cache-Control'=>'no-store']);
    }

    public function version(Request $request, Server $server, string $version): \Illuminate\Http\JsonResponse
    {
        $path=$this->path($request);
        $result=DB::transaction(function()use($request,$server,$path,$version){
            $fresh=Server::query()->lockForUpdate()->findOrFail($server->id);
            $actor=User::query()->findOrFail($request->user()->id);
            $fresh->validateCurrentState();
            $data=FileHistory::read($fresh,$actor,$path,$version);
            Activity::event('server:file.read')->property('file',$path)->property('version',$version)->log();
            return $data;
        });
        return response()->json($result,200,['Cache-Control'=>'no-store']);
    }

    public function write(Request $request, Server $server): \Illuminate\Http\JsonResponse
    {
        $path = $this->path($request);
        $revision = $request->header('X-NodeAevor-File-Revision');
        $content = $request->getContent();
        abort_unless(is_string($revision) && preg_match('/\A[a-f0-9]{64}\z/', $revision), 428, 'A current file revision is required.');
        abort_unless(FileRevision::text($content, $this->limit()), 422, 'Only bounded UTF-8 text files are supported.');
        $retain = $request->header('X-NodeAevor-Retain-Version') === '1';
        $actorId = $request->user()->id;
        return DB::transaction(function () use ($server, $path, $revision, $content, $actorId, $retain) {
            $fresh = Server::query()->lockForUpdate()->findOrFail($server->id);
            $actor = User::query()->findOrFail($actorId);
            // Preserve stock write permission as well as read/update; a legacy daemon may recreate a deleted path.
            foreach ([Permission::ACTION_FILE_READ_CONTENT, Permission::ACTION_FILE_UPDATE, Permission::ACTION_FILE_CREATE] as $permission) {
                abort_unless($actor->can($permission, $fresh), 403);
            }
            $fresh->validateCurrentState();
            LiveCutovers::assertConfigurationUnlocked($fresh);
            $current = $this->read($fresh, $path);
            abort_unless(FileRevision::matches($revision, $current), 409, 'The file changed on the server. Review the current version before saving.');
            if($retain && $current!==$content) FileHistory::retain($fresh,$actor,$path,$current);
            // The row lock serializes this endpoint only. Existing stock/SFTP/process writes may race this check.
            $this->files->setServer($fresh)->putContent($path, $content);
            $actual = $this->read($fresh, $path);
            abort_unless(hash_equals(FileRevision::digest($content), FileRevision::digest($actual)), 409, 'Write verification failed; inspect the server file before retrying.');
            Activity::event('server:file.write')->property('file', $path)->log();
            return response()->json(['revision' => FileRevision::digest($actual)], 200, ['Cache-Control'=>'no-store']);
        });
    }
}

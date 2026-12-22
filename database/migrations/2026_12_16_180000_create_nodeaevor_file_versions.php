<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::create('nodeaevor_file_versions',function(Blueprint $t){
            $t->uuid('id')->primary();$t->unsignedInteger('server_id');$t->unsignedInteger('owner_id');
            $t->char('path_digest',64);$t->char('revision',64);$t->unsignedInteger('bytes');
            $t->longText('ciphertext');$t->unsignedBigInteger('created_at');$t->unsignedBigInteger('expires_at')->index();
            $t->index(['server_id','owner_id','path_digest']);
            $t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $t->foreign('owner_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
    public function down():void {
        if(DB::table('nodeaevor_file_versions')->exists())throw new RuntimeException('Purge or archive encrypted file versions before rolling back.');
        Schema::drop('nodeaevor_file_versions');
    }
};

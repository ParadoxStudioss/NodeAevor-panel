<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('nodeaevor_install_attempts',function(Blueprint $t){
            $t->char('attempt',32)->primary();$t->unsignedInteger('server_id');$t->unsignedInteger('node_id');
            $t->boolean('reinstall');$t->char('egg_digest',64)->nullable();$t->string('state',24);$t->timestamps();$t->index(['server_id','state']);
        });
    }
    public function down(): void {
        if(DB::table('nodeaevor_install_attempts')->exists())throw new RuntimeException('Preserve install attempt history before rollback.');
        Schema::drop('nodeaevor_install_attempts');
    }
};

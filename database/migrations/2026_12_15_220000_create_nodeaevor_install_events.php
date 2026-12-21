<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        DB::table('nodeaevor_admin_documents')->insert(['section'=>'module_catalog','revision'=>0,'payload'=>'{}']);
        Schema::create('nodeaevor_install_events',function(Blueprint $t){
            $t->bigIncrements('id');$t->unsignedInteger('server_id');$t->unsignedInteger('node_id');
            $t->string('event',40);$t->string('before_status',32)->nullable();$t->string('after_status',32)->nullable();$t->timestamp('created_at');
            $t->index(['server_id','id']);
        });
        Schema::create('nodeaevor_provision_requests',function(Blueprint $t){
            $t->uuid('id')->primary();$t->unsignedInteger('user_id');$t->string('offer',64);$t->string('state',24);$t->unsignedInteger('server_id')->nullable();$t->timestamp('created_at');$t->timestamp('updated_at');$t->index(['user_id','created_at']);
        });
        Schema::create('nodeaevor_egg_reviews',function(Blueprint $t){
            $t->bigIncrements('id');$t->unsignedInteger('egg_id');$t->unsignedInteger('actor_id');$t->string('operation',16);$t->char('source_digest',64);$t->char('effective_digest',64);$t->timestamp('created_at');$t->index(['egg_id','id']);
        });
    }
    public function down(): void {
        if(DB::table('nodeaevor_install_events')->exists()||DB::table('nodeaevor_egg_reviews')->exists()||DB::table('nodeaevor_provision_requests')->exists()||DB::table('nodeaevor_admin_revisions')->where('section','module_catalog')->exists())throw new RuntimeException('Export Stage 09 evidence before rollback.');
        DB::table('nodeaevor_admin_documents')->where('section','module_catalog')->delete();
        Schema::drop('nodeaevor_provision_requests');Schema::drop('nodeaevor_egg_reviews');Schema::drop('nodeaevor_install_events');
    }
};

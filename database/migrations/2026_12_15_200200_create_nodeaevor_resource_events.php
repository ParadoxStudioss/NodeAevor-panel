<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void {
        Schema::create('nodeaevor_resource_events',function(Blueprint $t){
            $t->bigIncrements('id');$t->unsignedInteger('server_id');$t->string('kind',64);$t->string('resource',64);$t->boolean('automation_suppressed')->default(false);$t->timestamp('created_at');$t->timestamp('processed_at')->nullable();$t->index(['processed_at','id']);$t->index(['server_id','id']);$t->unique(['server_id','kind','resource'],'na_resource_event_identity');$t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }
    public function down():void {
        if(DB::table('nodeaevor_resource_events')->exists()){throw new RuntimeException('Preserve resource-event history before rollback.');}
        Schema::drop('nodeaevor_resource_events');
    }
};

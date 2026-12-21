<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_workflow_triggers',function(Blueprint $t){$t->string('id',32)->primary();$t->unsignedInteger('server_id');$t->unsignedInteger('actor_id');$t->string('name',100);$t->string('kind',16);$t->mediumText('definition');$t->string('cron',120)->nullable();$t->string('timezone',80)->nullable();$t->string('event_kind',64)->nullable();$t->text('secret')->nullable();$t->boolean('enabled')->default(true);$t->timestamp('next_run_at')->nullable();$t->timestamps();$t->index(['enabled','next_run_at']);$t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();});
  Schema::create('nodeaevor_workflow_trigger_receipts',function(Blueprint $t){$t->bigIncrements('id');$t->string('trigger_id',32);$t->string('event_id',64);$t->string('state',24);$t->string('run_id',32)->nullable();$t->timestamp('created_at');$t->unique(['trigger_id','event_id'],'na_trigger_event_unique');$t->foreign('trigger_id')->references('id')->on('nodeaevor_workflow_triggers')->cascadeOnDelete();});
 }
 public function down():void {Schema::drop('nodeaevor_workflow_trigger_receipts');Schema::drop('nodeaevor_workflow_triggers');}
};

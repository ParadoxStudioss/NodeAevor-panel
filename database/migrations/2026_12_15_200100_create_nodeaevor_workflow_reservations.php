<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void {
        if(DB::table('nodeaevor_workflow_runs')->whereIn('state',['active','unknown_reconcile','cancelled_reconcile'])->exists()){throw new RuntimeException('Reconcile active and uncertain workflow runs before installing the parallel runtime.');}
        Schema::create('nodeaevor_workflow_reservations',function(Blueprint $t){$t->unsignedInteger('server_id')->primary();$t->string('run_id',32);$t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();$t->foreign('run_id')->references('id')->on('nodeaevor_workflow_runs')->cascadeOnDelete();});
        Schema::create('nodeaevor_workflow_events',function(Blueprint $t){$t->bigIncrements('id');$t->string('run_id',32);$t->unsignedInteger('server_id');$t->string('node',48);$t->string('kind',32);$t->string('message',512);$t->timestamp('acknowledged_at')->nullable();$t->timestamp('created_at');$t->unique(['run_id','node']);$t->foreign('run_id')->references('id')->on('nodeaevor_workflow_runs')->cascadeOnDelete();$t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();});
    }
    public function down():void {
        if(DB::table('nodeaevor_workflow_reservations')->exists()||DB::table('nodeaevor_workflow_events')->exists()){throw new RuntimeException('Preserve workflow reservations and event history before rollback.');}
        Schema::drop('nodeaevor_workflow_events');Schema::drop('nodeaevor_workflow_reservations');
    }
};

<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_node_health',function(Blueprint $t){$t->unsignedInteger('node_id')->primary();$t->unsignedBigInteger('observed_at');$t->unsignedBigInteger('next_poll')->index();$t->string('health',24);$t->string('outcome',24);$t->unsignedSmallInteger('failures');$t->unsignedSmallInteger('successes');$t->unsignedSmallInteger('slow');$t->double('latency')->nullable();$t->string('mode',24)->nullable();$t->longText('inventory')->nullable();$t->longText('sample')->nullable();$t->longText('metrics')->nullable();$t->unsignedBigInteger('heartbeat')->nullable();$t->string('binding',64);});
  Schema::create('nodeaevor_node_samples',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id');$t->string('boot',36);$t->unsignedBigInteger('sampled_at')->index();$t->longText('metrics');$t->unique(['node_id','boot','sampled_at']);$t->index(['node_id','sampled_at']);});
  Schema::create('nodeaevor_node_rollups',function(Blueprint $t){$t->unsignedInteger('node_id');$t->unsignedBigInteger('hour')->index();$t->unsignedInteger('samples');$t->longText('ratios');$t->unsignedInteger('probe_count')->default(0);$t->unsignedInteger('probe_ok')->default(0);$t->unsignedInteger('latency_count')->default(0);$t->double('latency_sum')->default(0);$t->longText('series')->nullable();$t->primary(['node_id','hour']);});
  Schema::create('nodeaevor_probe_windows',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id');$t->unsignedBigInteger('window')->index();$t->string('outcome',24);$t->double('latency')->nullable();$t->unique(['node_id','window']);});
  Schema::create('nodeaevor_node_health_events',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id');$t->unsignedBigInteger('observed_at')->index();$t->string('kind',32);$t->string('state',24);$t->text('evidence');$t->index(['node_id','observed_at']);});
 }
 public function down():void {foreach(['nodeaevor_node_health_events','nodeaevor_probe_windows','nodeaevor_node_rollups','nodeaevor_node_samples','nodeaevor_node_health'] as $table){if(DB::table($table)->exists())throw new RuntimeException('Archive telemetry before rollback.');}foreach(['nodeaevor_node_health_events','nodeaevor_probe_windows','nodeaevor_node_rollups','nodeaevor_node_samples','nodeaevor_node_health'] as $table)Schema::drop($table);}
};

<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_incident_state',function(Blueprint $t){$t->unsignedInteger('node_id');$t->unsignedInteger('server_id')->default(0);$t->string('metric',32);$t->char('binding',64);$t->longText('document');$t->primary(['node_id','server_id','metric'],'na_incident_signal');});
  Schema::create('nodeaevor_incidents',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id')->index();$t->unsignedInteger('server_id')->default(0)->index();$t->string('metric',32);$t->unsignedBigInteger('opened');$t->unsignedBigInteger('closed')->nullable();$t->string('resolution',24)->nullable();$t->string('severity',16);$t->unsignedInteger('revision');$t->unsignedBigInteger('ack_at')->nullable();$t->unsignedInteger('ack_by')->nullable();$t->unsignedBigInteger('silence_until')->nullable();$t->unsignedBigInteger('observed');$t->unique(['node_id','server_id','metric','opened'],'na_incident_identity');});
  Schema::create('nodeaevor_incident_events',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedBigInteger('incident_id')->index();$t->unsignedInteger('revision');$t->string('kind',24);$t->unsignedBigInteger('observed');$t->unsignedInteger('actor')->nullable();$t->text('detail')->nullable();$t->unique(['incident_id','revision'],'na_incident_revision');});
  Schema::create('nodeaevor_incident_policies',function(Blueprint $t){$t->unsignedInteger('node_id');$t->string('metric',32);$t->text('document');$t->primary(['node_id','metric'],'na_incident_policy');});
  Schema::create('nodeaevor_incident_maintenance',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id')->index();$t->unsignedInteger('actor');$t->unsignedBigInteger('starts');$t->unsignedBigInteger('ends');$t->string('state',16);$t->string('reason',240);$t->boolean('emergency');$t->index(['state','starts','ends'],'na_maintenance_due');});
  Schema::create('nodeaevor_incident_heartbeat',function(Blueprint $t){$t->string('component',32)->primary();$t->unsignedBigInteger('observed');});
 }
 public function down():void { $tables=['nodeaevor_incident_heartbeat','nodeaevor_incident_maintenance','nodeaevor_incident_policies','nodeaevor_incident_events','nodeaevor_incidents','nodeaevor_incident_state'];foreach($tables as $table)if(DB::table($table)->exists())throw new RuntimeException('Archive incident history before rollback.');foreach($tables as $table)Schema::drop($table); }
};

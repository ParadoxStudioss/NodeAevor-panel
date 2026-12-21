<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_node_credential_events',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id');$t->unsignedInteger('actor_id');$t->string('event',32);$t->timestamp('created_at');});
  Schema::create('nodeaevor_node_enrollments',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('node_id')->index();$t->unsignedInteger('actor_id');$t->string('digest',64)->unique();$t->string('credential_revision',64);$t->unsignedBigInteger('expires_at');$t->unsignedBigInteger('consumed_at')->nullable();$t->unsignedBigInteger('revoked_at')->nullable();$t->timestamp('created_at');});
 }
 public function down():void {if(DB::table('nodeaevor_node_enrollments')->exists()||DB::table('nodeaevor_node_credential_events')->exists())throw new RuntimeException('Retain enrollment history before rollback.');Schema::drop('nodeaevor_node_enrollments');Schema::drop('nodeaevor_node_credential_events');}
};

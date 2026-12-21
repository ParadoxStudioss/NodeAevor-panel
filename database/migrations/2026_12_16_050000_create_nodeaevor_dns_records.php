<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_dns_records',function(Blueprint $t){$t->uuid('id')->primary();$t->unsignedInteger('server_id')->index();$t->unsignedInteger('allocation_id');$t->unsignedInteger('actor_id');$t->string('zone',32);$t->string('name',253);$t->string('type',4);$t->string('remote_id',32)->nullable();$t->string('state',24);$t->text('desired');$t->text('previous')->nullable();$t->timestamps();$t->unique(['zone','name','type']);});
  Schema::create('nodeaevor_dns_events',function(Blueprint $t){$t->bigIncrements('id');$t->uuid('record_id')->index();$t->unsignedInteger('actor_id');$t->string('event',24);$t->string('digest',64);$t->timestamp('created_at');});
 }
 public function down():void {if(DB::table('nodeaevor_dns_records')->exists()||DB::table('nodeaevor_dns_events')->exists())throw new RuntimeException('Retain DNS records and receipts before rollback.');Schema::drop('nodeaevor_dns_events');Schema::drop('nodeaevor_dns_records');}
};

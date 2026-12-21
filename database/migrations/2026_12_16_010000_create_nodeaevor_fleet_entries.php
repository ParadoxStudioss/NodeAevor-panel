<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_fleet_entries',function(Blueprint $t){
   $t->uuid('id')->primary();$t->uuid('batch')->index();$t->unsignedInteger('actor_id');$t->unsignedInteger('server_id')->index();$t->unsignedInteger('source_node');$t->unsignedInteger('target_node');$t->unsignedInteger('memory');$t->unsignedInteger('disk');$t->text('allocation_ids');$t->string('state',24);$t->unsignedTinyInteger('attempts')->default(0);$t->unsignedBigInteger('next_attempt_at')->default(0);$t->unsignedInteger('transfer_id')->nullable()->unique();$t->timestamps();$t->index(['state','created_at']);$t->unique(['batch','server_id']);
  });
 }
 public function down():void {if(DB::table('nodeaevor_fleet_entries')->exists())throw new RuntimeException('Retain fleet history before rollback.');Schema::drop('nodeaevor_fleet_entries');}
};

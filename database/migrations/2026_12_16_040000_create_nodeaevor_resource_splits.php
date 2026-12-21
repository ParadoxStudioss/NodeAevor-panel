<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {Schema::create('nodeaevor_resource_splits',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('actor_id');$t->unsignedInteger('source_id');$t->unsignedInteger('destination_id');$t->unsignedInteger('node_id');$t->string('digest',64);$t->text('plan');$t->timestamp('created_at');});}
 public function down():void {if(DB::table('nodeaevor_resource_splits')->exists())throw new RuntimeException('Retain resource split receipts before rollback.');Schema::drop('nodeaevor_resource_splits');}
};

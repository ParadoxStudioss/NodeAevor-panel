<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void {
        DB::table('nodeaevor_admin_documents')->insert(['section'=>'settings','revision'=>0,'payload'=>'{}']);
        Schema::create('nodeaevor_settings_events',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('actor_id');$t->uuid('correlation_id');$t->string('operation',32);$t->text('changed_keys');$t->text('before_values');$t->text('after_values');$t->timestamp('created_at');});
    }
    public function down():void {
        if(DB::table('nodeaevor_settings_events')->exists())throw new RuntimeException('Preserve settings event history before rollback.');
        Schema::drop('nodeaevor_settings_events');DB::table('nodeaevor_admin_documents')->where('section','settings')->delete();
    }
};

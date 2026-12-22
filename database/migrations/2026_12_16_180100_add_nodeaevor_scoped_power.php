<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::table('nodeaevor_staff_credentials',fn(Blueprint $t)=>$t->boolean('power_enabled')->default(false));
        Schema::create('nodeaevor_staff_power_receipts',function(Blueprint $t){
            $t->uuid('id')->primary();$t->uuid('credential_id')->index();$t->unsignedInteger('actor_id');$t->unsignedInteger('server_id');
            $t->unsignedInteger('reviewed_owner_id')->nullable();$t->string('action',12);$t->string('state',16);$t->unsignedBigInteger('created_at')->index();$t->unsignedBigInteger('updated_at');
        });
    }
    public function down():void {
        if(DB::table('nodeaevor_staff_power_receipts')->exists()||DB::table('nodeaevor_staff_credentials')->where('power_enabled',true)->exists())throw new RuntimeException('Revoke scoped power credentials and preserve receipts before rollback.');
        Schema::drop('nodeaevor_staff_power_receipts');Schema::table('nodeaevor_staff_credentials',fn(Blueprint $t)=>$t->dropColumn('power_enabled'));
    }
};

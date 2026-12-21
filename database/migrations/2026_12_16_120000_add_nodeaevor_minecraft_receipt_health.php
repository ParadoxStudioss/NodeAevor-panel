<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void{Schema::table('nodeaevor_minecraft_receipts',fn(Blueprint $t)=>$t->string('health',32)->default('unverified'));}
    public function down():void{if(DB::table('nodeaevor_minecraft_receipts')->where('health','!=','unverified')->exists())throw new RuntimeException('Archive isolated health evidence before rollback.');Schema::table('nodeaevor_minecraft_receipts',fn(Blueprint $t)=>$t->dropColumn('health'));}
};

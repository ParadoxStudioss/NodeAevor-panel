<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void { Schema::table('subusers',fn(Blueprint $t)=>$t->json('resource_scope')->nullable()); }
    public function down(): void {
        if (DB::table('subusers')->whereNotNull('resource_scope')->exists()) { throw new RuntimeException('Review and explicitly clear resource restrictions before rollback.'); }
        Schema::table('subusers',fn(Blueprint $t)=>$t->dropColumn('resource_scope'));
    }
};

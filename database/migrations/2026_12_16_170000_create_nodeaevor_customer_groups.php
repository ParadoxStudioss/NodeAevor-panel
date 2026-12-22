<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('nodeaevor_customer_groups', function(Blueprint $table) {
            $table->bigIncrements('id'); $table->string('name',80)->unique(); $table->timestamps();
        });
        Schema::create('nodeaevor_customer_group_members', function(Blueprint $table) {
            $table->unsignedInteger('user_id')->primary(); $table->unsignedBigInteger('group_id');
            $table->index('group_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('group_id')->references('id')->on('nodeaevor_customer_groups')->restrictOnDelete();
        });
    }
    public function down(): void {
        if (DB::table('nodeaevor_customer_groups')->exists()) throw new RuntimeException('Preserve group identities and role history; disable the feature rather than dropping populated tables.');
        Schema::drop('nodeaevor_customer_group_members'); Schema::drop('nodeaevor_customer_groups');
    }
};

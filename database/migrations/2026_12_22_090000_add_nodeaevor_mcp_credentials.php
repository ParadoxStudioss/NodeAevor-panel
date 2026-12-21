<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void {
        Schema::table('nodeaevor_staff_credentials', function(Blueprint $table) {
            $table->string('audience', 12)->default('staff');
            $table->char('binding_digest', 64)->nullable();
        });
        Schema::create('nodeaevor_mcp_approvals', function(Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('credential_id')->index();
            $table->unsignedInteger('actor_id');
            $table->unsignedInteger('server_id');
            $table->char('binding_digest',64);
            $table->string('action',12);
            $table->string('state',12)->index();
            $table->unsignedInteger('reviewer_id')->nullable();
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('expires_at')->index();
            $table->unsignedBigInteger('reviewed_at')->nullable();
        });
        Schema::create('nodeaevor_mcp_events', function(Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('credential_id')->index();
            $table->unsignedInteger('actor_id');
            $table->unsignedInteger('server_id');
            $table->string('tool',48);
            $table->string('outcome',16);
            $table->unsignedBigInteger('occurred_at')->index();
        });
    }
    public function down(): void {
        if (DB::table('nodeaevor_staff_credentials')->where('audience','mcp')->exists()
            || DB::table('nodeaevor_mcp_approvals')->exists() || DB::table('nodeaevor_mcp_events')->exists()) {
            throw new RuntimeException('MCP history exists; controlled rollback required.');
        }
        Schema::drop('nodeaevor_mcp_events');
        Schema::drop('nodeaevor_mcp_approvals');
        Schema::table('nodeaevor_staff_credentials',fn(Blueprint $table)=>$table->dropColumn(['audience','binding_digest']));
    }
};

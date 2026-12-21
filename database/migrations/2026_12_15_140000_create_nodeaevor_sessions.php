<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->char('binding', 64)->unique();
            $table->char('credential_stamp', 64);
            $table->unsignedBigInteger('authenticated_at');
            $table->unsignedBigInteger('last_seen_at');
            $table->unsignedBigInteger('expires_at')->index();
            $table->unsignedBigInteger('revoked_at')->nullable();
            $table->index(['user_id', 'revoked_at']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_sessions')->exists()) {
            throw new RuntimeException('Session history exists; use the documented rollback procedure.');
        }
        Schema::drop('nodeaevor_sessions');
    }
};

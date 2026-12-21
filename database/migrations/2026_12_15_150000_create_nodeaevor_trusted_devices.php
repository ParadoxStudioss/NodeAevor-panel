<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_trusted_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->char('secret_hash', 64)->unique();
            $table->char('credential_stamp', 64);
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('expires_at')->index();
            $table->unsignedBigInteger('revoked_at')->nullable();
            $table->index(['user_id', 'revoked_at']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_trusted_devices')->exists()) {
            throw new RuntimeException('Trusted device history exists; use the documented rollback procedure.');
        }
        Schema::drop('nodeaevor_trusted_devices');
    }
};

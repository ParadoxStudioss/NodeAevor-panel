<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_staff_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('server_id');
            $table->char('secret_hash', 64)->unique();
            $table->char('credential_stamp',64);
            $table->char('role_head',64);
            $table->string('allowed_ip',45)->nullable();
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('expires_at')->index();
            $table->unsignedBigInteger('revoked_at')->nullable();
            $table->unsignedBigInteger('last_used_at')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_staff_credentials')->exists()) { throw new RuntimeException('Credential history exists; perform controlled rollback.'); }
        Schema::drop('nodeaevor_staff_credentials');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_external_identities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->string('provider', 16);
            $table->char('identity_hash',64)->unique();
            $table->char('provider_stamp',64);
            $table->char('credential_stamp',64);
            $table->unsignedBigInteger('created_at');
            $table->unique(['user_id','provider']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_external_identities')->exists()) { throw new RuntimeException('Identity records exist; follow the documented rollback procedure.'); }
        Schema::drop('nodeaevor_external_identities');
    }
};

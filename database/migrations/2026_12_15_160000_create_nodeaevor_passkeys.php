<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_passkeys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->string('name', 80);
            $table->string('credential_id', 1400)->charset('ascii')->collation('ascii_bin')->unique();
            $table->json('credential');
            $table->char('credential_stamp', 64)->default('');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('nodeaevor_identity_challenges', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->char('binding', 64)->index();
            $table->string('kind', 64);
            $table->unsignedInteger('user_id')->nullable();
            $table->char('credential_stamp', 64)->nullable();
            $table->text('payload');
            $table->unsignedBigInteger('expires_at')->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_passkeys')->exists() || DB::table('nodeaevor_identity_challenges')->exists()) {
            throw new RuntimeException('Identity records exist; follow the documented rollback procedure.');
        }
        Schema::drop('nodeaevor_identity_challenges');
        Schema::drop('nodeaevor_passkeys');
    }
};

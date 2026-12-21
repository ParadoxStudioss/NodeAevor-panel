<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_ownership', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('state', 16);
            $table->unsignedInteger('owner_id')->nullable();
            $table->char('claim_hash', 64)->nullable();
            $table->timestamp('claim_expires_at')->nullable();
            $table->unsignedTinyInteger('claim_attempts')->default(0);
            $table->unsignedBigInteger('revision')->default(0);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::create('nodeaevor_owner_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('action', 32);
            $table->unsignedInteger('previous_owner_id')->nullable();
            $table->unsignedInteger('owner_id')->nullable();
            $table->unsignedBigInteger('revision');
            $table->timestamp('created_at');
        });
        // Never silently promote an existing administrator or infer a new owner.
        $existing = DB::table('users')->exists() || DB::table('servers')->exists()
            || DB::table('nodes')->exists() || DB::table('activity_logs')->exists();
        DB::table('nodeaevor_ownership')->insert(['id' => 1, 'state' => $existing ? 'legacy' : 'unclaimed']);
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_ownership')->where(function ($query) {
            $query->whereNotNull('owner_id')->orWhereNotNull('claim_hash');
        })->exists()
            || DB::table('nodeaevor_owner_events')->exists()) {
            throw new RuntimeException('Ownership history exists: use the documented backup/recovery procedure, not destructive rollback.');
        }
        Schema::dropIfExists('nodeaevor_owner_events');
        Schema::dropIfExists('nodeaevor_ownership');
    }
};

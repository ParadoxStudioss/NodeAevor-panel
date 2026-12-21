<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_restore_attempts', function (Blueprint $table) {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('backup_id');
            $table->uuid('attempt')->unique();
            $table->string('state', 24);
            $table->unsignedBigInteger('started_at');
            $table->unsignedBigInteger('finished_at')->nullable();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }
    public function down(): void
    {
        if (DB::table('nodeaevor_restore_attempts')->whereIn('state', ['pending', 'uncertain'])->exists()) {
            throw new RuntimeException('Resolve pending restore attempts before rollback.');
        }
        Schema::drop('nodeaevor_restore_attempts');
    }
};

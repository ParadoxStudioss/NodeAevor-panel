<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        Schema::create('nodeaevor_workspace_preferences', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->primary();
            $table->unsignedInteger('revision');
            $table->text('preferences');
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
    public function down(): void {
        if (DB::table('nodeaevor_workspace_preferences')->exists()) throw new RuntimeException('Archive or clear account workspace preferences before rollback.');
        Schema::drop('nodeaevor_workspace_preferences');
    }
};

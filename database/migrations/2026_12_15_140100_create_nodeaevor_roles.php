<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 80)->unique();
            $table->string('description', 240);
            $table->char('color', 7);
            $table->unsignedBigInteger('revision')->default(1);
            $table->json('grants');
            $table->timestamps();
        });
        Schema::create('nodeaevor_role_memberships', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedInteger('user_id');
            $table->unsignedBigInteger('expires_at')->nullable();
            $table->primary(['role_id', 'user_id']);
            $table->index(['user_id', 'expires_at']);
            $table->foreign('role_id')->references('id')->on('nodeaevor_roles')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('nodeaevor_role_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('actor_id');
            $table->unsignedBigInteger('role_id');
            $table->string('action', 24);
            $table->unsignedBigInteger('occurred_at');
            $table->uuid('correlation_id');
            $table->text('payload');
            $table->char('previous_digest', 64);
            $table->char('digest', 64);
        });
    }

    public function down(): void
    {
        foreach (['nodeaevor_role_events', 'nodeaevor_role_memberships', 'nodeaevor_roles'] as $name) {
            if (DB::table($name)->exists()) { throw new RuntimeException('Role history exists. Use controlled compatibility rollback, not destructive migration.'); }
        }
        Schema::drop('nodeaevor_role_events');
        Schema::drop('nodeaevor_role_memberships');
        Schema::drop('nodeaevor_roles');
    }
};

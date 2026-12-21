<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::table('schedules', function(Blueprint $table) { $table->uuid('nodeaevor_run_id')->nullable(); });
        Schema::table('tasks', function(Blueprint $table) { $table->unsignedInteger('nodeaevor_author_id')->nullable(); });
        Schema::create('nodeaevor_schedule_receipts', function(Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('schedule_id');
            $table->unsignedInteger('task_id');
            $table->uuid('run_id');
            $table->string('action', 16);
            $table->string('state', 24);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['run_id','task_id']);
            $table->index(['server_id','schedule_id','id'], 'na_schedule_history_scope');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }
    public function down(): void {
        if (DB::table('nodeaevor_schedule_receipts')->where('state','claimed')->exists()) { throw new RuntimeException('Reconcile claimed schedule receipts before rollback.'); }
        if (DB::table('schedules')->whereNotNull('nodeaevor_run_id')->exists()) { throw new RuntimeException('Resolve active schedule runs before rollback.'); }
        Schema::drop('nodeaevor_schedule_receipts');
        Schema::table('tasks', function(Blueprint $table) { $table->dropColumn('nodeaevor_author_id'); });
        Schema::table('schedules', function(Blueprint $table) { $table->dropColumn('nodeaevor_run_id'); });
    }
};

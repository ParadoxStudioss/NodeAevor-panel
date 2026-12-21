<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('nodeaevor_workflow_runs', function(Blueprint $table) {
            $table->string('id',32)->primary();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('actor_id');
            $table->mediumText('definition');
            $table->mediumText('journal');
            $table->text('pending')->nullable();
            $table->string('state',32);
            $table->timestamps();
            $table->index(['state','updated_at']);
            $table->index(['server_id','created_at']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }
    public function down(): void {
        if (DB::table('nodeaevor_workflow_runs')->whereIn('state',['active','unknown_reconcile','cancelled_reconcile'])->exists()) { throw new RuntimeException('Reconcile active or uncertain workflow runs before rollback.'); }
        Schema::drop('nodeaevor_workflow_runs');
    }
};

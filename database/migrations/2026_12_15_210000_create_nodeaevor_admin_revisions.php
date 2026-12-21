<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('nodeaevor_admin_documents', function (Blueprint $t) {
            $t->string('section', 32)->primary(); $t->unsignedBigInteger('revision')->default(0); $t->text('payload'); $t->timestamp('updated_at')->nullable();
        });
        Schema::create('nodeaevor_admin_revisions', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->string('section', 32); $t->unsignedBigInteger('revision'); $t->unsignedInteger('actor_id'); $t->uuid('correlation_id'); $t->string('operation', 32); $t->text('payload'); $t->timestamp('created_at'); $t->unique(['section', 'revision']);
        });
        foreach (['brand', 'modules', 'templates'] as $section) DB::table('nodeaevor_admin_documents')->insert(['section'=>$section, 'revision'=>0, 'payload'=>'{}']);
    }
    public function down(): void {
        if (DB::table('nodeaevor_admin_revisions')->exists()) throw new RuntimeException('Export administrative revision history before rollback.');
        Schema::drop('nodeaevor_admin_revisions'); Schema::drop('nodeaevor_admin_documents');
    }
};

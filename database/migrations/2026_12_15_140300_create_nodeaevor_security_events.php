<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodeaevor_security_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('event_id')->unique();
            $table->unsignedInteger('user_id');
            $table->string('kind',64);
            $table->uuid('subject_id');
            $table->unsignedBigInteger('occurred_at')->index();
            $table->index(['user_id','id']);
        });
    }

    public function down(): void
    {
        if (DB::table('nodeaevor_security_events')->exists()) { throw new RuntimeException('Security history exists; perform controlled rollback.'); }
        Schema::drop('nodeaevor_security_events');
    }
};

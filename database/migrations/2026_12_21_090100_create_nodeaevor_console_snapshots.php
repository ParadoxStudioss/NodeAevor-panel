<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        Schema::create('nodeaevor_console_snapshots',function(Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedInteger('server_id');
            $t->unsignedInteger('owner_id');
            $t->unsignedInteger('line_count');
            $t->longText('ciphertext');
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('expires_at')->index();
            $t->index(['server_id','owner_id']);
            $t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $t->foreign('owner_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
    public function down():void {
        if(DB::table('nodeaevor_console_snapshots')->exists())throw new RuntimeException('Archive or purge stored console snapshots before rollback.');
        Schema::drop('nodeaevor_console_snapshots');
    }
};

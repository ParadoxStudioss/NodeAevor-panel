<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_status_publication',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->unsignedInteger('revision')->default(0);$t->unsignedInteger('published_revision')->default(0);$t->longText('draft')->nullable();$t->longText('published')->nullable();$t->boolean('enabled')->default(false);$t->boolean('subscriptions')->default(false);$t->unsignedInteger('notify_revision')->default(0);$t->unsignedBigInteger('published_at')->nullable();});
  DB::table('nodeaevor_status_publication')->insert(['id'=>1]);
  Schema::create('nodeaevor_status_snapshot',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->unsignedInteger('revision');$t->longText('payload');$t->unsignedBigInteger('generated_at');});
  Schema::create('nodeaevor_status_observations',function(Blueprint $t){$t->char('service_key',32)->primary();$t->unsignedBigInteger('observed_at');$t->string('state',16);$t->char('binding',64);});
  Schema::create('nodeaevor_status_days',function(Blueprint $t){$t->char('service_key',32);$t->unsignedBigInteger('day');foreach(['operational','degraded','down','maintenance'] as $s)$t->unsignedInteger($s)->default(0);$t->primary(['service_key','day']);$t->index('day');});
  Schema::create('nodeaevor_status_audit',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('actor');$t->unsignedInteger('revision');$t->string('operation',16);$t->char('digest',64);$t->unsignedBigInteger('created_at');});
  Schema::create('nodeaevor_status_mail_budget',function(Blueprint $t){$t->unsignedBigInteger('day')->primary();$t->unsignedInteger('signups')->default(0);$t->unsignedInteger('sends')->default(0);});
  Schema::create('nodeaevor_status_subscribers',function(Blueprint $t){$t->char('id',32)->primary();$t->char('address_hash',64)->unique();$t->text('address');$t->string('state',16)->index();$t->char('confirm_hash',64)->nullable();$t->text('confirmation')->nullable();$t->unsignedBigInteger('created_at');$t->unsignedBigInteger('confirmed_at')->nullable();$t->unsignedBigInteger('expires_at')->nullable();$t->unsignedInteger('last_revision')->default(0);$t->string('delivery_state',16)->default('pending');$t->unsignedBigInteger('claimed_at')->nullable();$t->index(['state','last_revision']);});
 }
 public function down():void {foreach(['subscribers','audit','days','observations','snapshot'] as $name){if(DB::table('nodeaevor_status_'.$name)->exists())throw new RuntimeException('Archive and review public status records before schema rollback.');}if(DB::table('nodeaevor_status_publication')->where('id',1)->where('revision','>',0)->exists())throw new RuntimeException('Archive reviewed publication before rollback.');foreach(['subscribers','mail_budget','audit','days','observations','snapshot','publication'] as $name)Schema::dropIfExists('nodeaevor_status_'.$name);}
};

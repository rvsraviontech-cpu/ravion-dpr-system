<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('client_mobile_push_deliveries', function (Blueprint $t) {
   $t->id(); $t->uuid('notification_id'); $t->unsignedBigInteger('registration_id');
   $t->unsignedBigInteger('session_id'); $t->char('token_hash',64);
   $t->string('status',20)->default('pending'); $t->unsignedInteger('attempts')->default(0);
   $t->string('outcome',40)->nullable(); $t->timestamps();
   $t->unique(['notification_id','registration_id','token_hash'],'cmpd_event_device_unique');
   $t->index(['status','updated_at']);
  });
 }
 public function down(): void { Schema::dropIfExists('client_mobile_push_deliveries'); }
};

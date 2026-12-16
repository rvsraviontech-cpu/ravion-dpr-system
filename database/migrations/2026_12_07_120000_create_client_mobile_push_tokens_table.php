<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('client_mobile_push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_access_token_id')->unique()->constrained('personal_access_tokens', 'id', 'cmp_session_fk')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('encrypted_token');
            $table->string('platform', 10);
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('client_mobile_push_tokens');
    }
};

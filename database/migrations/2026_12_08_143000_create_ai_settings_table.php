<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            $table->string('provider_preset', 40)->default('gemini');
            $table->string('base_url', 300)->nullable();
            $table->text('api_key_encrypted')->nullable();
            $table->string('api_key_last4', 8)->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('max_tokens')->default(1200);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
    }
};

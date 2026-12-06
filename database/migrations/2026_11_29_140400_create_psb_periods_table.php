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
        Schema::create('psb_periods', function (Blueprint $table) {
            $table->id();
            $table->string('year', 32);
            $table->boolean('is_active')->default(false);
            $table->boolean('is_open')->default(true);
            $table->boolean('show_banner')->default(true);
            $table->string('banner_image')->nullable();
            $table->json('schedule')->nullable();
            $table->text('requirements')->nullable();
            $table->json('fees')->nullable();
            $table->text('flow')->nullable();
            $table->string('brochure_path')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'is_open']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('psb_periods');
    }
};

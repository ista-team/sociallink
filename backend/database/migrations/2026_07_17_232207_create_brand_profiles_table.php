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
        Schema::create('brand_profiles', function (Blueprint $table) {
            $table->id();
             $table->foreignId('workspace_id')
        ->constrained()
        ->cascadeOnDelete();

    $table->string('brand_name');
    $table->string('industry')->nullable();
    $table->string('website')->nullable();
    $table->text('products_services')->nullable();
    $table->text('target_audience')->nullable();
    $table->string('brand_tone')->nullable();
    $table->string('language')->nullable();
    $table->string('country')->nullable();
    $table->json('brand_colors')->nullable();
    $table->string('logo_url')->nullable();
    $table->text('ai_summary')->nullable();
            $table->timestamps();
               $table->unique('workspace_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('brand_profiles');
    }
};

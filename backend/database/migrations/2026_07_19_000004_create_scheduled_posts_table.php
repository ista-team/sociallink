<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('publication_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('social_account_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->timestamp('scheduled_at');
            $table->string('status')->default('pending'); // pending, dispatched, published, failed, cancelled
            $table->string('n8n_execution_id')->nullable(); // n8n workflow execution reference
            $table->text('error_message')->nullable();
            $table->integer('retry_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_posts');
    }
};

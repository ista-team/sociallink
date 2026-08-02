<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        \Illuminate\Support\Facades\DB::statement('DROP TABLE IF EXISTS social_accounts CASCADE');

        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('workspace_id')
                ->nullable()
                ->constrained()
                ->cascadeOnDelete();

            $table->string('provider');
            $table->string('provider_user_id');
            $table->string('provider_name')->nullable();
            $table->string('provider_email')->nullable();
            $table->text('avatar')->nullable();

            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();

            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->unique([
                'user_id',
                'workspace_id',
                'provider',
                'provider_user_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('chart_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('market_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('signal_id')->nullable()->constrained()->nullOnDelete();
            $table->text('image_url')->nullable();
            $table->string('image_type', 32)->default('chart'); // chart | news | other
            $table->string('detected_symbol', 32)->nullable();
            $table->string('timeframe', 24)->nullable();
            $table->string('direction', 16)->default('neutral'); // buy | sell | neutral
            $table->string('execution', 16)->default('now'); // now | limit | wait
            $table->string('strategy', 32)->default('GEMINI');
            $table->decimal('entry', 18, 5)->nullable();
            $table->decimal('stop_loss', 18, 5)->nullable();
            $table->decimal('tp1', 18, 5)->nullable();
            $table->decimal('tp2', 18, 5)->nullable();
            $table->decimal('take_profit', 18, 5)->nullable();
            $table->decimal('risk_reward', 6, 2)->nullable();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->string('headline', 255)->nullable();
            $table->text('entry_reason');
            $table->json('key_observations')->nullable();
            $table->text('risk_warning')->nullable();
            $table->string('model_used', 64)->nullable();
            $table->text('user_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_analyses');
    }
};

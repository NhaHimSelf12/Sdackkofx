<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('chart_analyses', function (Blueprint $table) {
            $table->json('chart_annotations')->nullable()->after('key_observations');
            $table->json('analysis_breakdown')->nullable()->after('chart_annotations');
        });
    }

    public function down(): void
    {
        Schema::table('chart_analyses', function (Blueprint $table) {
            $table->dropColumn(['chart_annotations', 'analysis_breakdown']);
        });
    }
};

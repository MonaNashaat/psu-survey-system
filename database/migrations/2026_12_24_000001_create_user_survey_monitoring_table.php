<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_survey_monitoring', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supervisor_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('monitored_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(
                ['supervisor_user_id', 'monitored_user_id'],
                'monitoring_supervisor_monitored_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_survey_monitoring');
    }
};

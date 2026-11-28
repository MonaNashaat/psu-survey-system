<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_templates', function (Blueprint $table) {
            $table->enum('scope_level', ['university', 'faculty', 'department', 'course'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('survey_templates', function (Blueprint $table) {
            $table->enum('scope_level', ['university', 'faculty', 'department'])->change();
        });
    }
};

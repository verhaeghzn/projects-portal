<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_search_logs', function (Blueprint $table) {
            $table->id();
            $table->text('query');
            $table->string('thesis_type')->nullable();
            $table->string('division_slug')->nullable();
            $table->unsignedInteger('result_count')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->boolean('used_semantic')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_search_logs');
    }
};

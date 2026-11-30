<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('owner', 100)->default('');
            $table->string('link', 500)->nullable();
            $table->date('planned_for')->nullable();
            $table->date('released_on')->nullable()->index();
            $table->foreignId('created_by_id')->nullable()->constrained('participants')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_items');
    }
};

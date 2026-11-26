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
        Schema::create('boards', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $table->string('phase')->default('writing');
            $table->unsignedTinyInteger('votes_per_participant')->default(3);
            $table->foreignId('facilitator_id')->nullable()->constrained('participants')->nullOnDelete();
            $table->timestamp('facilitator_seen_at')->nullable();
            $table->timestamp('timer_ends_at')->nullable();
            $table->string('discussed_type')->nullable();
            $table->unsignedBigInteger('discussed_id')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('boards');
    }
};

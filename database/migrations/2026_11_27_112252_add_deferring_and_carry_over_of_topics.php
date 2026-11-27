<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->timestamp('deferred_at')->nullable();
            $table->boolean('carried_over')->default(false);
        });

        Schema::table('clusters', function (Blueprint $table) {
            $table->timestamp('deferred_at')->nullable();
        });

        Schema::table('boards', function (Blueprint $table) {
            $table->foreignUlid('carried_over_from_id')->nullable()->constrained('boards')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('carried_over_from_id');
        });

        Schema::table('clusters', function (Blueprint $table) {
            $table->dropColumn('deferred_at');
        });

        Schema::table('cards', function (Blueprint $table) {
            $table->dropColumn(['deferred_at', 'carried_over']);
        });
    }
};

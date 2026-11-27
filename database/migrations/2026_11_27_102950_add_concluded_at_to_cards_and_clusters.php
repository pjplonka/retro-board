<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['cards', 'clusters'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->timestamp('concluded_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['cards', 'clusters'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('concluded_at');
            });
        }
    }
};

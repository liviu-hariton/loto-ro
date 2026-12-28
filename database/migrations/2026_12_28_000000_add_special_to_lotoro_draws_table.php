<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A special draw takes place on the same date as a regular one
        Schema::table('lotoro_draws', function (Blueprint $table) {
            $table->boolean('special')->default(false)->after('draw_date');
        });
    }

    public function down(): void
    {
        Schema::table('lotoro_draws', function (Blueprint $table) {
            $table->dropColumn('special');
        });
    }
};

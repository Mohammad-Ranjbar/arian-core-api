<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incident_sources', function (Blueprint $table) {
            $table->boolean('man')->default(false);
            $table->boolean('method')->default(false);
            $table->boolean('material')->default(false);
            $table->boolean('machine')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('incident_sources', function (Blueprint $table) {
            $table->dropColumn(['man', 'method', 'material', 'machine']);
        });
    }
};

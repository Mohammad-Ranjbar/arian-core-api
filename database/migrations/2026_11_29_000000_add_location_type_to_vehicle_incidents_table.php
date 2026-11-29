<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vehicle_incidents', function (Blueprint $table) {
            $table->enum('location_type', ['dpu_in', 'dpu_off'])->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_incidents', function (Blueprint $table) {
            $table->dropIndex(['location_type']);
            $table->dropColumn('location_type');
        });
    }
};

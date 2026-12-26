<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('two_bins', function (Blueprint $table) {
            $table->id();
            $table->string('item_no');
            $table->string('variant_code')->nullable();
            $table->string('unit_of_measure_code');
            $table->string('item_reference_no');
            $table->text('description');
            $table->string('location_code');
            $table->decimal('quantity', 20, 6);
            $table->string('number_of_basket')->nullable();
            $table->string('work_center_code');
            $table->string('work_center_shelf')->nullable();
            $table->decimal('consumption_quantity', 20, 6)->nullable();
            $table->string('bin_code');
            $table->string('new_location_code');
            $table->string('production_bin_code');
            $table->string('item_make_code')->nullable();
            $table->foreignId('production_line_id')->constrained();
            $table->timestamp('scan_at')->nullable();
            $table->timestamp('send_at')->nullable();
            $table->string('document_no')->nullable();
            $table->foreignId('sender_id')->nullable()->constrained('users');
            $table->foreignId('scanner_id')->nullable()->constrained('users');
            $table->json('data');
            $table->timestamps();

            $table->index(['item_reference_no', 'production_line_id', 'send_at']);
            $table->index(['send_at', 'scan_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('two_bins');
    }
};

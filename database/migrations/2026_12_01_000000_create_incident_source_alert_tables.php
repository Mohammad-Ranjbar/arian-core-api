<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_source_alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('element_id')->constrained()->cascadeOnDelete();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->string('intensity', 8);
            $table->unsignedInteger('supervisor_threshold');
            $table->text('supervisor_message');
            $table->unsignedInteger('manager_threshold');
            $table->text('manager_message');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('activation')->default(1);
            $table->unsignedBigInteger('match_count')->default(0);
            $table->boolean('supervisor_alerted')->default(false);
            $table->boolean('manager_alerted')->default(false);
            $table->timestamps();
            $table->unique(['element_id', 'incident_id', 'intensity'], 'incident_source_alert_match_unique');
        });

        Schema::create('incident_source_alert_recipients', function (Blueprint $table) {
            $table->foreignId('rule_id')->constrained('incident_source_alert_rules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 10);
            $table->primary(['rule_id', 'audience', 'user_id'], 'incident_source_alert_recipient_primary');
        });

        Schema::create('incident_source_alert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->nullable()->constrained('incident_source_alert_rules')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('activation');
            $table->string('audience', 10);
            $table->text('message');
            $table->string('status', 12)->default('pending');
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_source_alert_deliveries');
        Schema::dropIfExists('incident_source_alert_recipients');
        Schema::dropIfExists('incident_source_alert_rules');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The alert rules, the notification channels, and the issue_signals outbox.
 * The Rust ingest writes a signal for a new issue, a regression or a
 * threshold match. The Laravel alert dispatcher reads the signals and sends
 * the notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The config holds the email address, the Slack or Discord webhook URL,
        // or the webhook URL and secret. The model encrypts it with APP_KEY.
        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('name');
            $table->text('config');
            $table->boolean('is_active')->default(true);
            $table->text('last_error')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();

            $table->index('organization_id');
        });

        // The trigger is new_issue, regression or threshold. A threshold rule
        // matches when an issue gets threshold_count events in
        // threshold_window_minutes.
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger', 32);
            $table->unsignedInteger('threshold_count')->nullable();
            $table->unsignedInteger('threshold_window_minutes')->nullable();
            $table->string('environment', 64)->nullable();
            $table->unsignedInteger('cooldown_minutes')->default(60);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_fired_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'is_active']);
        });

        Schema::create('alert_rule_channel', function (Blueprint $table) {
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_channel_id')->constrained()->cascadeOnDelete();

            $table->primary(['alert_rule_id', 'notification_channel_id']);
        });

        Schema::create('issue_signals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->uuid('event_id')->nullable();
            $table->foreignId('alert_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->json('data')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('processed_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);

            $table->index(['processed_at', 'id']);
            $table->index('issue_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_signals');
        Schema::dropIfExists('alert_rule_channel');
        Schema::dropIfExists('alert_rules');
        Schema::dropIfExists('notification_channels');
    }
};

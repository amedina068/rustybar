<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The issues, the events, the event tags and the hourly counters. The Rust
 * ingest writes these tables in batches. docs/schema.md describes each
 * column and its writer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64);
            $table->string('secondary_hash', 64)->nullable();
            $table->unsignedSmallInteger('grouping_version')->default(1);
            $table->string('title', 1024);
            $table->string('culprit', 1024)->nullable();
            $table->string('level', 16);
            $table->string('platform', 32)->nullable();
            $table->string('status', 20)->default('unresolved');
            $table->boolean('is_regression')->default(false);
            $table->timestamp('regressed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolved_in_release', 200)->nullable();
            $table->timestamp('muted_until')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_seen');
            $table->timestamp('last_seen');
            $table->unsignedBigInteger('times_seen')->default(0);
            $table->unsignedInteger('users_seen')->default(0);
            $table->string('first_release', 200)->nullable();
            $table->string('last_release', 200)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'fingerprint']);
            $table->index(['project_id', 'secondary_hash']);
            $table->index(['project_id', 'status', 'last_seen']);
        });

        // The payload is the full event as zstd-compressed JSON. The other
        // columns are copies of the fields that the dashboard searches.
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_id');
            $table->timestamp('received_at');
            $table->timestamp('occurred_at')->nullable();
            $table->string('environment', 64)->nullable();
            $table->string('release', 200)->nullable();
            $table->string('level', 16);
            $table->string('platform', 32)->nullable();
            $table->string('user_id', 128)->nullable();
            $table->binary('payload');
            $table->unsignedInteger('payload_size');

            $table->unique(['project_id', 'event_id']);
            $table->index(['issue_id', 'received_at']);
            $table->index(['project_id', 'received_at']);
            $table->index(['project_id', 'release']);
            $table->index(['project_id', 'environment']);
            $table->index(['project_id', 'user_id']);
        });

        // project_id and issue_id are copies of the event columns, so a tag
        // search needs no join. The event foreign key deletes the tags.
        Schema::create('event_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('issue_id');
            $table->string('key', 64);
            $table->string('value', 200);

            $table->index(['project_id', 'key', 'value']);
            $table->index(['issue_id', 'key', 'value']);
            $table->index('event_id');
        });

        // One row for each issue and each hour (UTC). The rows stay when the
        // retention job removes old events.
        Schema::create('issue_hourly_counts', function (Blueprint $table) {
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->timestamp('hour');
            $table->unsignedInteger('count')->default(0);

            $table->primary(['issue_id', 'hour']);
            $table->index(['project_id', 'hour']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_hourly_counts');
        Schema::dropIfExists('event_tags');
        Schema::dropIfExists('events');
        Schema::dropIfExists('issues');
    }
};

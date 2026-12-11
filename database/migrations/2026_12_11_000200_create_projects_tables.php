<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The projects, their ingest keys, and the releases and environments that the
 * events of a project name. docs/schema.md describes the columns that the
 * Rust ingest reads and writes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The id of a project is the project id in the Sentry DSN.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('platform', 32)->nullable();
            $table->unsignedSmallInteger('grouping_version')->default(1);
            $table->boolean('scrub_defaults')->default(true);
            $table->json('scrub_rules')->nullable();
            $table->unsignedInteger('rate_limit_per_minute')->nullable();
            $table->unsignedSmallInteger('event_retention_days')->default(90);
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        // A Sentry public key (kind sentry) or a Rollbar access token (kind
        // rollbar, scope post_server_item or post_client_item). The ingest
        // reloads its key cache when updated_at changes.
        Schema::create('project_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->string('public_key', 64)->unique();
            $table->string('scope', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('rate_limit_per_minute')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index('project_id');
            $table->index('updated_at');
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('version', 200);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'version']);
        });

        Schema::create('environments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64);
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('environments');
        Schema::dropIfExists('releases');
        Schema::dropIfExists('project_keys');
        Schema::dropIfExists('projects');
    }
};

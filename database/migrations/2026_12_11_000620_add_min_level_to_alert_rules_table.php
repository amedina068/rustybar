<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The level filter of an alert rule. When it is set, the rule matches only
 * the issues of this level or of a more severe level. Only Laravel reads the
 * column. The Rust ingest does not read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_rules', function (Blueprint $table) {
            $table->string('min_level', 16)->nullable()->after('environment');
        });
    }

    public function down(): void
    {
        Schema::table('alert_rules', function (Blueprint $table) {
            $table->dropColumn('min_level');
        });
    }
};

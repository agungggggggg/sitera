<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_verifications', function (Blueprint $table): void {
            $table->unsignedInteger('versi')->default(1)->after('report_id');
            $table->index('report_id', 'report_verifications_report_id_index');
            $table->dropUnique(['report_id']);
            $table->unique(['report_id', 'versi'], 'report_verifications_report_version_unique');
        });
    }

    public function down(): void
    {
        Schema::table('report_verifications', function (Blueprint $table): void {
            $table->dropUnique('report_verifications_report_version_unique');
            $table->unique('report_id');
            $table->dropIndex('report_verifications_report_id_index');
            $table->dropColumn('versi');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'notifications_notifiable_read_created_idx');
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->index(['cpcl_id', 'status', 'dikirim_pada', 'id'], 'reports_cpcl_status_sent_id_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_notifiable_read_created_idx');
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->dropIndex('reports_cpcl_status_sent_id_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('apps_api.professor_sync_evento')) {
            return;
        }
        if (Schema::hasColumn('apps_api.professor_sync_evento', 'erro')) {
            return;
        }

        Schema::table('apps_api.professor_sync_evento', function (Blueprint $table): void {
            $table->text('erro')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('apps_api.professor_sync_evento') && Schema::hasColumn('apps_api.professor_sync_evento', 'erro')) {
            Schema::table('apps_api.professor_sync_evento', function (Blueprint $table): void {
                $table->dropColumn('erro');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('apps_api_reuniao_rsvp')) {
            Schema::create('apps_api_reuniao_rsvp', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('reuniao_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('status', 24)->default('confirmado');
                $table->timestamps();
                $table->unique(['reuniao_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('apps_api_reuniao_rsvp');
    }
};

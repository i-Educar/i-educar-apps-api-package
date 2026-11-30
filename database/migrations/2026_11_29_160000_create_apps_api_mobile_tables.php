<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('apps_api_devices')) {
            Schema::create('apps_api_devices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('device_name', 120);
                $table->string('platform', 32)->default('android');
                $table->string('push_token', 512);
                $table->string('perfil', 32)->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'device_name']);
            });
        }

        if (! Schema::hasTable('apps_api_reunioes')) {
            Schema::create('apps_api_reunioes', function (Blueprint $table): void {
                $table->id();
                $table->string('titulo');
                $table->date('data');
                $table->string('hora', 8)->nullable();
                $table->string('local')->nullable();
                $table->text('descricao')->nullable();
                $table->unsignedBigInteger('escola_id')->nullable()->index();
                $table->boolean('ativo')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('apps_api_conteudos')) {
            Schema::create('apps_api_conteudos', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 64)->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('turma_id')->index();
                $table->string('titulo');
                $table->string('tipo', 32)->default('atividade');
                $table->date('data')->nullable();
                $table->text('descricao')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('apps_api_conteudos');
        Schema::dropIfExists('apps_api_reunioes');
        Schema::dropIfExists('apps_api_devices');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kintare_server_bindings')) {
            return;
        }

        Schema::create('kintare_server_bindings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->unique();
            $table->string('kintare_server_id', 128)->nullable()->index();
            $table->string('control_mode', 32)->default('REALM');
            $table->string('loki_version', 64)->nullable();
            $table->string('loki_sha256', 64)->nullable();
            $table->timestamp('loki_installed_at')->nullable();
            $table->string('connector_mode', 32)->nullable();
            $table->unsignedInteger('connector_port')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('server_id')
                ->references('id')
                ->on('servers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kintare_server_bindings');
    }
};

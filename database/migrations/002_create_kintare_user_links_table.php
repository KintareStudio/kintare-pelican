<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('kintare_user_links')) {
            return;
        }

        Schema::create('kintare_user_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->string('kintare_user_id', 128)->unique();
            $table->string('kintare_username', 128)->nullable();
            $table->string('kintare_email', 255)->nullable();
            $table->boolean('is_kintare_admin')->default(false);
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kintare_user_links');
    }
};

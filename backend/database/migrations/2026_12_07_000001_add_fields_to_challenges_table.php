<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->string('category')->default('Umum')->after('description');
            $table->text('criteria')->nullable()->after('category');
            $table->enum('verification', ['yolo', 'photo', 'none'])->default('photo')->after('criteria');
            $table->unsignedTinyInteger('daily_quota')->default(1)->after('verification');
        });
    }

    public function down(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['category', 'criteria', 'verification', 'daily_quota']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('award_templates', function (Blueprint $table) {
            $table->id();

            // šeimos ID: pas tave family_id = pirminis tėvo user_id
            $table->unsignedBigInteger('family_id')->index();

            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_lemo');

            $table->timestamps();

            // jei nori FK, šeima pas tave yra per users.family_id
            $table->foreign('family_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('award_templates');
    }
};

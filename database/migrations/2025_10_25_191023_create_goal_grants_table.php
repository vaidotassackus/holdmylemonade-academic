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
        Schema::create('goal_grants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('granted_by')->constrained('users');
            $t->unsignedInteger('amount');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_grants');
    }
};

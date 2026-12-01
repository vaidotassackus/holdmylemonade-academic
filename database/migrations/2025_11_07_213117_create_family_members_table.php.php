<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('family_members')) {
            return;
        }

        Schema::create('family_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Tik suaugusiems: šeimos vaidmuo (ne "kid"). Leisime tik nustatytas reikšmes.
            $table->enum('role_in_family', ['father', 'mother', 'guardian', 'other'])->default('other');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['family_id', 'user_id']); // tas pats user negali būti pririštas prie tos pačios šeimos du kartus
            $table->index(['family_id', 'role_in_family']);
            $table->index(['family_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_members');
    }
};

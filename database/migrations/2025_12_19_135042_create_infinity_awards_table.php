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
        Schema::create('infinity_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->onDelete('cascade');
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->string('title');
            $table->text('description')->nullable();
            $table->integer('price_lemo')->default(10);
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_generated_at')->nullable();
            $table->timestamps();

            $table->index(['family_id', 'is_active']);
        });

        // Add infinity_award_id to awards table to track which awards are infinity awards
        Schema::table('awards', function (Blueprint $table) {
            $table->foreignId('infinity_award_id')->nullable()->constrained('infinity_awards')->onDelete('set null');
            $table->index('infinity_award_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->dropForeign(['infinity_award_id']);
            $table->dropIndex(['infinity_award_id']);
            $table->dropColumn('infinity_award_id');
        });

        Schema::dropIfExists('infinity_awards');
    }
};

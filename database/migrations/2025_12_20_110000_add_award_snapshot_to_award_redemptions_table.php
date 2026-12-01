<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('award_redemptions', function (Blueprint $table) {
            $table->string('award_title')->nullable()->after('award_id');
            $table->text('award_description')->nullable()->after('award_title');
            $table->integer('award_price_lemo')->nullable()->after('award_description');
            $table->string('award_image')->nullable()->after('award_price_lemo');
            $table->unsignedBigInteger('award_created_by')->nullable()->after('award_image');
            $table->unsignedBigInteger('award_infinity_award_id')->nullable()->after('award_created_by');
        });
    }

    public function down(): void
    {
        Schema::table('award_redemptions', function (Blueprint $table) {
            $table->dropColumn([
                'award_title',
                'award_description',
                'award_price_lemo',
                'award_image',
                'award_created_by',
                'award_infinity_award_id',
            ]);
        });
    }
};

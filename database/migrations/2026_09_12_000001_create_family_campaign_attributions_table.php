<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_campaign_attributions', function (Blueprint $table) {
            $table->foreignId('family_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('campaign_code', 64);
            $table->string('variant_code', 48);
            $table->string('attribution_rule', 32);
            $table->dateTime('touched_at');
            $table->dateTime('created_at');
            $table->index(['campaign_code', 'variant_code'], 'family_campaign_variant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_campaign_attributions');
    }
};

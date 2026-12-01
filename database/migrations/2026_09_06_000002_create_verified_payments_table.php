<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verified_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('transaction_id', 191);
            $table->string('subscription_id', 191);
            $table->string('analytics_id', 64)->unique();
            $table->decimal('amount', 14, 4);
            $table->string('currency', 3);
            $table->string('kind', 24);
            $table->dateTime('paid_at');
            $table->dateTime('refunded_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'transaction_id']);
            $table->index(['family_id', 'paid_at']);
        });
        // Hash-only refund tombstones handle a refund arriving before the purchase webhook.
        Schema::create('payment_refund_markers', function (Blueprint $table) {
            $table->string('analytics_id', 64)->primary();
            $table->dateTime('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refund_markers');
        Schema::dropIfExists('verified_payments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wallet_transactions')) {
            Schema::create('wallet_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id'); // kam priklauso Lemo
                $table->string('reason')->nullable();  // pvz. "goal_grant:#123", "reward_redeem:#45"
                $table->enum('type', ['credit', 'debit'])->index(); // pinigų kryptis
                $table->integer('amount'); // lemo vienetais; credit +, debit - (arba naudok vien teigiamą ir žiūrėk type)
                $table->timestamps();

                $table->index(['user_id', 'created_at']);
                // jei turi users lentelę:
                // $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};

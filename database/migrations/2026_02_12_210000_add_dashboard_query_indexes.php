<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addIndexIfPossible('users', 'users_family_role_idx', ['family_id', 'role']);
        $this->addIndexIfPossible('users', 'users_family_created_at_idx', ['family_id', 'created_at']);

        $this->addIndexIfPossible('goals', 'goals_family_created_at_idx', ['family_id', 'created_at']);
        $this->addIndexIfPossible('goals', 'goals_family_updated_at_idx', ['family_id', 'updated_at']);
        $this->addIndexIfPossible('goals', 'goals_family_child_created_at_idx', ['family_id', 'child_id', 'created_at']);

        if (Schema::hasColumn('awards', 'consumed_at')) {
            $this->addIndexIfPossible('awards', 'awards_family_consumed_created_at_idx', ['family_id', 'consumed_at', 'created_at']);
        } else {
            $this->addIndexIfPossible('awards', 'awards_family_created_at_idx', ['family_id', 'created_at']);
        }

        $this->addIndexIfPossible('award_redemptions', 'award_redemptions_family_created_at_idx', ['family_id', 'created_at']);
        $this->addIndexIfPossible('award_redemptions', 'award_redemptions_family_status_created_at_idx', ['family_id', 'status', 'created_at']);
        $this->addIndexIfPossible('award_redemptions', 'award_redemptions_child_created_at_idx', ['child_id', 'created_at']);

        $this->addIndexIfPossible('weekly_challenges', 'weekly_challenges_family_rewarded_at_idx', ['family_id', 'rewarded_at']);
        $this->addIndexIfPossible('wallet_transactions', 'wallet_transactions_user_amount_created_at_idx', ['user_id', 'amount', 'created_at']);
    }

    public function down(): void
    {
        $this->dropIndexIfPossible('users', 'users_family_role_idx');
        $this->dropIndexIfPossible('users', 'users_family_created_at_idx');

        $this->dropIndexIfPossible('goals', 'goals_family_created_at_idx');
        $this->dropIndexIfPossible('goals', 'goals_family_updated_at_idx');
        $this->dropIndexIfPossible('goals', 'goals_family_child_created_at_idx');

        $this->dropIndexIfPossible('awards', 'awards_family_consumed_created_at_idx');
        $this->dropIndexIfPossible('awards', 'awards_family_created_at_idx');

        $this->dropIndexIfPossible('award_redemptions', 'award_redemptions_family_created_at_idx');
        $this->dropIndexIfPossible('award_redemptions', 'award_redemptions_family_status_created_at_idx');
        $this->dropIndexIfPossible('award_redemptions', 'award_redemptions_child_created_at_idx');

        $this->dropIndexIfPossible('weekly_challenges', 'weekly_challenges_family_rewarded_at_idx');
        $this->dropIndexIfPossible('wallet_transactions', 'wallet_transactions_user_amount_created_at_idx');
    }

    private function addIndexIfPossible(string $tableName, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        foreach ($columns as $column) {
            if (! Schema::hasColumn($tableName, $column)) {
                return;
            }
        }

        try {
            Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                $table->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            // Ignore duplicate index errors for mixed legacy schemas.
        }
    }

    private function dropIndexIfPossible(string $tableName, string $indexName): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        try {
            Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                $table->dropIndex($indexName);
            });
        } catch (\Throwable $e) {
            // Ignore missing index errors for mixed legacy schemas.
        }
    }
};

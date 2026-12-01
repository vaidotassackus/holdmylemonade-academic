<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 0) užtikrinam, kad families lentelė egzistuoja
        if (! Schema::hasTable('families')) {
            // jei jos nėra, nieko nedarom (ar gali mesti išimtį, jei nori)
            return;
        }

        // 1) pridėti stulpelį, jei jo nėra
        if (! Schema::hasColumn('users', 'family_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('family_id')->nullable()->after('role');
            });
        } else {
            // 1a) sutvarkyti tipą į BIGINT UNSIGNED NULL (be DBAL, per raw SQL)
            try {
                DB::statement('ALTER TABLE `users` MODIFY `family_id` BIGINT UNSIGNED NULL');
            } catch (\Throwable $e) {
                // jei jau teisingas tipas, ok
            }
        }

        // 2) nunulinti blogas nuorodas (našlaičiai) prieš dedant FK
        // (MySQL neleidžia pridėti FK, jei yra eilučių su neegzistuojančia reikšme)
        try {
            DB::statement('
                UPDATE `users`
                LEFT JOIN `families` ON `families`.`id` = `users`.`family_id`
                SET `users`.`family_id` = NULL
                WHERE `users`.`family_id` IS NOT NULL
                  AND `families`.`id` IS NULL
            ');
        } catch (\Throwable $e) {
            // ignore
        }

        // 3) pridėti FK (jei dar nėra)
        Schema::table('users', function (Blueprint $table) {
            try {
                $table->foreign('family_id', 'users_family_id_foreign')
                    ->references('id')->on('families')
                    ->nullOnDelete(); // ON DELETE SET NULL
            } catch (\Throwable $e) {
                // jei jau yra, ignoruojam
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // nuimam FK jei yra
            try {
                $table->dropForeign('users_family_id_foreign');
            } catch (\Throwable $e) {
                try {
                    $table->dropForeign(['family_id']);
                } catch (\Throwable $e2) {
                    // ignore
                }
            }

            // stulpelį galima palikti, bet jei nori, šalink
            // if (Schema::hasColumn('users', 'family_id')) {
            //     $table->dropColumn('family_id');
            // }
        });
    }
};

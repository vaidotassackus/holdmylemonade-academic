<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Replaces dashes used as punctuation in the published articles with commas,
 * colons, periods or parentheses. The edits were decided per occurrence from a
 * copy of the production texts (database/data/article-dash-edits.json).
 *
 * Each edit only applies where its "before" text still occurs exactly once, so
 * a text changed in admin since then is left alone. updated_at is not touched:
 * this is a punctuation fix, not new content.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->apply('before', 'after');
    }

    public function down(): void
    {
        $this->apply('after', 'before');
    }

    private function apply(string $from, string $to): void
    {
        $edits = json_decode(file_get_contents(database_path('data/article-dash-edits.json')), true);
        $applied = 0;
        $skipped = 0;

        foreach (collect($edits)->groupBy(fn (array $edit) => $edit['locale'].'/'.$edit['slug']) as $group) {
            $row = DB::table('article_translations')
                ->where('locale', $group[0]['locale'])
                ->where('slug', $group[0]['slug'])
                ->first();

            if (! $row) {
                $skipped += count($group);

                continue;
            }

            $values = [];
            $faqs = $row->faqs === null ? null : json_decode($row->faqs, true);

            foreach ($group as $edit) {
                $field = $edit['field'];
                $isFaq = str_starts_with($field, 'faqs.');
                $current = $isFaq
                    ? data_get($faqs, substr($field, 5))
                    : ($values[$field] ?? $row->{$field});

                if (! is_string($current) || substr_count($current, $edit[$from]) !== 1) {
                    $skipped++;

                    continue;
                }

                $updated = str_replace($edit[$from], $edit[$to], $current);

                if ($isFaq) {
                    data_set($faqs, substr($field, 5), $updated);
                    $values['faqs'] = json_encode($faqs);
                } else {
                    $values[$field] = $updated;
                }

                $applied++;
            }

            if ($values !== []) {
                DB::table('article_translations')->where('id', $row->id)->update($values);
            }
        }

        Log::info('Article dash edits', ['direction' => $from.'->'.$to, 'applied' => $applied, 'skipped' => $skipped]);
    }
};

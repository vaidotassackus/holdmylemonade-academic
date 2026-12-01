<?php

namespace App\Console\Commands;

use App\Services\FamilyGrowthReportService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ShowFamilyGrowth extends Command
{
    protected $signature = 'growth:report {--as-of= : Exclusive cutoff date YYYY-MM-DD} {--timezone= : Calendar timezone} {--json : Output JSON without personal data}';

    protected $description = 'Read family activation, retention and premium evidence without sending email';

    public function handle(FamilyGrowthReportService $reports): int
    {
        $timezone = $this->option('timezone') ?: config('growth.timezone');
        try {
            if (! in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
                throw new \InvalidArgumentException;
            }
            $date = $this->option('as-of');
            if ($date && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! CarbonImmutable::hasFormatWithModifiers($date, 'Y-m-d'))) {
                throw new \InvalidArgumentException;
            }
            $asOf = $date ? CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone) : CarbonImmutable::now($timezone)->startOfDay();
            if ($date && $asOf->toDateString() !== $date) {
                throw new \InvalidArgumentException;
            }
            if ($asOf > CarbonImmutable::now($timezone)->startOfDay()) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            $this->error('Use a valid timezone and a cutoff date no later than today.');

            return self::FAILURE;
        }
        $report = $reports->build($asOf, $timezone);
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('Cutoff (exclusive): '.$report['as_of_exclusive']);
            foreach ($report['views'] as $segment => $view) {
                $s = $view['summary'];
                $this->line("{$segment}: {$s['families']} families; active7={$s['active7']}; active30={$s['active30']}; W2={$s['w2']['active']}/{$s['w2']['eligible']}; W4={$s['w4']['active']}/{$s['w4']['eligible']}");
            }
            $this->warn($report['definitions']['history']);
        }

        return self::SUCCESS;
    }
}

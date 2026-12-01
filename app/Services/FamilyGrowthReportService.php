<?php

namespace App\Services;

use App\Models\Family;
use App\Models\PremiumSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FamilyGrowthReportService
{
    public function build(CarbonImmutable $asOf, string $timezone = 'Europe/Vilnius'): array
    {
        $asOf = $asOf->utc();
        $ownerIds = array_map('intval', config('growth.owner_family_ids', []));
        $testIds = array_map('intval', config('growth.test_family_ids', []));
        $demoIds = Family::query()->demo()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rows = [];
        foreach (Family::where('created_at', '<', $asOf)->get(['id', 'created_at']) as $family) {
            $rows[$family->id] = [
                'id' => $family->id,
                'registered_at' => CarbonImmutable::parse($family->created_at)->utc(),
                'segment' => in_array($family->id, $demoIds, true) ? 'demo' : (in_array($family->id, $testIds, true) ? 'test' : (in_array($family->id, $ownerIds, true) ? 'owner' : 'external')),
                'child_created' => false, 'goal_created' => false, 'award_created' => false, 'goal_completed' => false,
                'reward_requested' => false, 'reward_approved' => false,
                'onboarding_first_win' => false, 'onboarding_completed' => false, 'onboarding_skipped' => false,
                'first72' => false, 'w2' => false, 'w4' => false,
                'last7' => [], 'last30' => [], 'completions' => 0,
                'entry_point' => 'unknown', 'platform' => 'unknown',
                'landing_type' => 'unknown', 'landing_path' => null,
                'campaign_code' => 'unknown', 'variant_code' => 'unknown', 'paid' => false,
                'inactivity_reason' => null,
            ];
        }
        $campaignDataAvailable = Schema::hasTable('family_campaign_attributions');
        $reasonDataAvailable = Schema::hasTable('inactivity_reasons');
        if ($reasonDataAvailable) {
            // The latest answer of each family before the cutoff (two parents may both answer).
            foreach (DB::table('inactivity_reasons')->where('answered_at', '<', $asOf)->orderBy('answered_at')->orderBy('id')->get(['family_id', 'reason']) as $answer) {
                if (isset($rows[$answer->family_id])) {
                    $rows[$answer->family_id]['inactivity_reason'] = $answer->reason;
                }
            }
        }
        $paymentDataAvailable = Schema::hasTable('verified_payments');
        $campaignRegistry = config('growth.campaigns', []);
        if ($campaignDataAvailable) {
            foreach (DB::table('family_campaign_attributions')->where('created_at', '<', $asOf)->cursor() as $attribution) {
                $campaign = $campaignRegistry[$attribution->campaign_code] ?? null;
                if (! isset($rows[$attribution->family_id]) || ! is_array($campaign)
                    || $attribution->attribution_rule !== 'session_last_touch_30d_v1'
                    || ! in_array($attribution->variant_code, $campaign['variants'], true)) {
                    continue;
                }
                $rows[$attribution->family_id]['campaign_code'] = $attribution->campaign_code;
                $rows[$attribution->family_id]['variant_code'] = $attribution->variant_code;
            }
        }
        if ($paymentDataAvailable) {
            foreach (DB::table('verified_payments')->whereIn('provider', ['stripe', 'revenuecat'])
                ->where('paid_at', '<', $asOf)->where('amount', '>', 0)->whereNull('refunded_at')
                ->get(['family_id', 'paid_at']) as $payment) {
                if (isset($rows[$payment->family_id]) && CarbonImmutable::parse($payment->paid_at, 'UTC') >= $rows[$payment->family_id]['registered_at']) {
                    $rows[$payment->family_id]['paid'] = true;
                }
            }
        }
        $historical = 0;
        $live = 0;
        $firstLive = null;
        $endLocal = $asOf->setTimezone($timezone);
        $last7Start = $endLocal->subDays(7)->utc();
        $last30Start = $endLocal->subDays(30)->utc();
        foreach (DB::table('family_growth_events')->where('occurred_at', '<', $asOf)->orderBy('occurred_at')->orderBy('id')->cursor() as $event) {
            if (! isset($rows[$event->family_id])) {
                continue;
            }
            $row = &$rows[$event->family_id];
            $at = CarbonImmutable::parse($event->occurred_at, 'UTC');
            if ($event->provenance === 'historical') {
                $historical++;
            } else {
                $live++;
                $firstLive ??= $at->toIso8601String();
            }
            if ($event->event === 'family_registered' && $event->provenance === 'live') {
                $row['entry_point'] = $event->entry_point ?: 'unknown';
                $row['platform'] = $event->platform;
                $row['landing_type'] = ($event->landing_type ?? null) ?: 'unknown';
                $row['landing_path'] = ($event->landing_path ?? null) ?: null;
            }
            if (array_key_exists($event->event, $row)) {
                $row[$event->event] = true;
            }
            if ($event->event === 'goal_completed') {
                $row['completions']++;
                $registered = $row['registered_at'];
                $row['first72'] = $row['first72'] || ($at >= $registered && $at < $registered->addHours(72));
                $row['w2'] = $row['w2'] || ($at >= $registered->addDays(7) && $at < $registered->addDays(14));
                $row['w4'] = $row['w4'] || ($at >= $registered->addDays(21) && $at < $registered->addDays(28));
                $day = $at->setTimezone($timezone)->toDateString();
                if ($at >= $last7Start) {
                    $row['last7'][$day] = true;
                }
                if ($at >= $last30Start) {
                    $row['last30'][$day] = true;
                }
            }
            unset($row);
        }
        $views = [];
        foreach (['real', 'external', 'owner', 'demo', 'test', 'all'] as $segment) {
            $selected = array_values(array_filter($rows, fn ($row) => match ($segment) {
                'all' => true,
                'real' => in_array($row['segment'], ['external', 'owner'], true),
                default => $row['segment'] === $segment,
            }));
            $cohorts = [];
            $entryPoints = [];
            $landingTypes = [];
            $landingPages = [];
            $platforms = [];
            $campaigns = [];
            $variants = [];
            foreach ($selected as $row) {
                $cohorts[$row['registered_at']->setTimezone($timezone)->format('Y-m')][] = $row;
                $entryPoints[$row['entry_point']][] = $row;
                $landingTypes[$row['landing_type']][] = $row;
                if ($row['landing_path'] !== null) {
                    $landingPages[$row['landing_path']][] = $row;
                }
                $platforms[$row['platform']][] = $row;
                $campaigns[$row['campaign_code']][] = $row;
                $variants[$row['campaign_code']][$row['variant_code']][] = $row;
            }
            ksort($cohorts);
            ksort($landingPages);
            uasort($landingPages, fn ($a, $b) => count($b) <=> count($a));
            ksort($campaigns);
            ksort($variants);
            foreach ($variants as $code => &$groups) {
                foreach ($campaignRegistry[$code]['variants'] ?? [] as $variant) {
                    $groups[$variant] ??= [];
                }
                ksort($groups);
            }
            unset($groups);
            $views[$segment] = [
                'summary' => $this->summarize($selected, $asOf, $last7Start, $last30Start),
                'cohorts' => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), $cohorts),
                'entry_points' => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), $entryPoints),
                'landing_types' => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), $landingTypes),
                'landing_pages' => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), array_slice($landingPages, 0, 50, true)),
                'platforms' => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), $platforms),
                'campaigns' => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), $campaigns),
                'campaign_variants' => array_map(fn ($groups) => array_map(fn ($group) => $this->summarize($group, $asOf, $last7Start, $last30Start), $groups), $variants),
                'premium_now' => $this->premium(array_column($selected, 'id')),
                'inactivity_reasons' => $this->reasons($selected),
            ];
        }

        return [
            'as_of_exclusive' => $asOf->toIso8601String(), 'timezone' => $timezone,
            'generated_at' => now()->toIso8601String(),
            'data_sources' => ['campaign_attributions' => $campaignDataAvailable, 'verified_payments' => $paymentDataAvailable, 'inactivity_reasons' => $reasonDataAvailable],
            'evidence' => ['historical' => $historical, 'live' => $live, 'first_live_event_at' => $firstLive],
            'views' => $views,
            'definitions' => [
                'activity' => 'Bent vienas užfiksuotas tikslo atlikimas; tai nėra prisijungimai. Nauji atlikimo įvykiai išlieka tikslą vėliau atvėrus arba ištrynus.',
                'activation_72h' => 'Atlikimas per pirmas 72 val.; vardiklyje tik šeimos, kurioms praėjo 72 val.',
                'w2' => 'Atlikimas nuo 7 iki 14 parų po registracijos; tik šeimos, kurioms praėjo 14 parų.',
                'w4' => 'Atlikimas nuo 21 iki 28 parų po registracijos; tik šeimos, kurioms praėjo 28 paros.',
                'history' => 'Istorija importuota iš išlikusių įrašų. Ištrinti ir atverti tikslai neatkurti. Senų apdovanojimų patvirtinimo laikas apytikslis (updated_at).',
                'premium' => 'Premium stulpeliai rodo dabartinę būseną, ne pasirinktą istorinę datą. Rankiniai suteikimai ir bandomieji periodai nėra mokėjimai; senos tiekėjo prenumeratos be mokėjimo įrašo rodomos atskirai.',
                'platform' => 'Platforma ir įėjimo vieta fiksuojama nuo naujo matavimo pradžios. Android GA4 pradėjo rinkti tik 2026 m. vasaros viduryje; ankstesnė GA4 aprėptis nepilna. ios ir android yra v1 programėlė, ios_v2 ir android_v2 nauja native programėlė; iki 2026-11-24 v2 veiksmai pažymėti kaip web.',
                'landing' => 'Pirmas viešas puslapis, kurį svečias atidarė toje naršyklės sesijoje prieš registraciją: tipas (home, article, article_index, tool, comparison, campaign_page, page) ir kelias be užklausos parametrų. Fiksuojama nuo 2026-12 visoms žiniatinklio registracijoms, sutikimo nereikia, nes kampanijos kodas, nukreipęs puslapis ir paspaudimo ID nesaugomi. Programėlėse registruotos šeimos lieka unknown: jas rodo platforma. Rodoma iki 50 dažniausių kelių.',
                'inactivity_reasons' => 'Neaktyvumo priežastys: vieno paspaudimo atsakymai iš priminimo laiško tėvams (nuo 2026-12). Skaičiuojamos šeimos, ne paspaudimai: jei atsakė keli tėvai ar tas pats tėvas pakeitė atsakymą, lieka paskutinis. Atsakymų nėra = niekas nepaspaudė, ne „viskas gerai“.',
                'onboarding' => 'onboarding_completed ir onboarding_skipped fiksuojami nuo 2026-12; senesnės šeimos šiuose stulpeliuose lieka 0. onboarding_first_win: tėvai paskutiniame vedlio žingsnyje kartu su vaiku pažymėjo pirmą tikslą. Toks atlikimas nėra goal_completed, todėl į aktyvumą, 72 val., W2 ir W4 neįskaičiuojamas.',
                'segments' => 'Tikros šeimos: išorinės ir savininko šeimos, be demo ir testinių. Savininkas: tik GROWTH_OWNER_FAMILY_IDS. Testai: tik GROWTH_TEST_FAMILY_IDS. Demo: šeimos, pažymėtos kaip demonstracinės (families.is_demo). Administratoriaus prieiga šeimų grupavimo nekeičia.',
                'campaigns' => 'Kampanija ir variantas susiejami tik kuriant naują šeimą su sutikimu, pagal paskutinį sesijos rinkodaros kontaktą per 30 parų. Neužfiksuota nereiškia organinio šaltinio. Senos registracijos ir programėlių diegimai reklamai nepriskiriami. Reklamos rezultatams rinkitės išorines šeimas.',
                'payments' => 'Su mokėjimu: unikalios šeimos su teigiamu serverio patvirtintu mokėjimu iki pasirinktos datos. Pratęsimai šeimos nedubliuoja. Dabar žinomi grąžinimai atmetami, todėl istorinis skaičius gali mažėti; tai nėra Premium būsena ar pajamų suma.',
            ],
        ];
    }

    private function summarize(array $rows, CarbonImmutable $asOf, CarbonImmutable $last7, CarbonImmutable $last30): array
    {
        $count = fn ($predicate) => count(array_filter($rows, $predicate));
        $result = [
            'families' => count($rows),
            'new7' => $count(fn ($r) => $r['registered_at'] >= $last7),
            'new30' => $count(fn ($r) => $r['registered_at'] >= $last30),
            'active7' => $count(fn ($r) => count($r['last7']) > 0),
            'active30' => $count(fn ($r) => count($r['last30']) > 0),
            'weekly_active_2_days' => $count(fn ($r) => count($r['last7']) >= 2),
            'completions' => array_sum(array_column($rows, 'completions')),
            'paid_families' => $count(fn ($r) => $r['paid']),
        ];
        foreach (['child_created', 'goal_created', 'award_created', 'goal_completed', 'reward_requested', 'reward_approved', 'onboarding_first_win', 'onboarding_completed', 'onboarding_skipped'] as $event) {
            $result[$event] = $count(fn ($r) => $r[$event]);
        }
        foreach (['first72' => 3, 'w2' => 14, 'w4' => 28] as $key => $days) {
            $eligible = array_filter($rows, fn ($r) => $r['registered_at']->addDays($days) <= $asOf);
            $active = count(array_filter($eligible, fn ($r) => $r[$key]));
            $result[$key] = ['eligible' => count($eligible), 'active' => $active, 'rate' => count($eligible) ? round($active / count($eligible) * 100, 1) : null];
        }

        return $result;
    }

    private function reasons(array $rows): array
    {
        $counts = array_fill_keys(['no_time', 'kid_lost_interest', 'hard_to_start', 'not_what_we_need'], 0);
        foreach ($rows as $row) {
            if (isset($counts[$row['inactivity_reason'] ?? ''])) {
                $counts[$row['inactivity_reason']]++;
            }
        }

        return $counts;
    }

    private function premium(array $familyIds): array
    {
        $groups = ['confirmed_paid' => [], 'provider_unverified' => [], 'trial' => [], 'granted' => [], 'demo' => [], 'sandbox' => []];
        foreach (PremiumSubscription::active()->whereIn('family_id', $familyIds)->get() as $subscription) {
            $metadata = $subscription->metadata ?? [];
            $key = match (true) {
                $subscription->provider === 'demo' => 'demo',
                strtoupper($metadata['environment'] ?? '') === 'SANDBOX' => 'sandbox',
                $subscription->status === 'trialing' || ($subscription->trial_ends_at && $subscription->trial_ends_at->isFuture()) || strtoupper($metadata['period_type'] ?? '') === 'TRIAL' => 'trial',
                ! in_array($subscription->provider, ['stripe', 'revenuecat'], true) => 'granted',
                default => 'provider_unverified',
            };
            if ($key === 'provider_unverified' && Schema::hasTable('verified_payments') && DB::table('verified_payments')->where('family_id', $subscription->family_id)->where('provider', $subscription->provider)->where('subscription_id', $subscription->provider_subscription_id)->whereNull('refunded_at')->where('paid_at', '<=', now())->where('amount', '>', 0)->exists()) {
                $key = 'confirmed_paid';
            }
            $groups[$key][$subscription->family_id] = true;
        }

        return array_map('count', $groups);
    }
}

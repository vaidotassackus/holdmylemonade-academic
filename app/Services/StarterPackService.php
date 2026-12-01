<?php

namespace App\Services;

use App\Models\Award;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StarterPackService
{
    public function catalogFor(User $user): array
    {
        if ($user->role !== 'parent' || ! $user->family_id || $this->kidsForFamily($user)->isEmpty()) {
            return [];
        }

        $locale = $this->locale();

        return collect($this->definitions())
            ->map(function (array $pack, string $id) use ($locale) {
                return [
                    'id' => $id,
                    'title' => $this->pick($pack['title'], $locale),
                    'lead' => $this->pick($pack['lead'], $locale),
                    'age_label' => $this->pick($pack['age'], $locale),
                    'scope_label' => $this->scopeLabel($locale),
                    'goal_count' => count($pack['goals']),
                    'reward_count' => count($pack['awards']),
                    'goals' => collect($pack['goals'])
                        ->map(fn (array $goal) => $this->pick($goal['title'], $locale))
                        ->values()
                        ->all(),
                    'awards' => collect($pack['awards'])
                        ->map(fn (array $award) => $this->pick($award['title'], $locale))
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    public function shouldShowForEarlyFamily(User $user, array $context = []): bool
    {
        if ($user->role !== 'parent' || ! $user->family_id || $this->kidsForFamily($user)->isEmpty()) {
            return false;
        }

        $pendingWork = (int) ($context['pending_redemptions'] ?? 0) + (int) ($context['pending_suggestions'] ?? 0);
        if ($pendingWork > 0) {
            return false;
        }

        $liveGoals = (int) ($context['goals_active'] ?? 0) + (int) ($context['goals_pending'] ?? 0);
        $activeAwards = (int) ($context['awards_active'] ?? 0);

        return $liveGoals <= 2 && $activeAwards <= 2;
    }

    public function installFor(User $user, string $packId): array
    {
        if ($user->role !== 'parent' || ! $user->family_id) {
            throw ValidationException::withMessages([
                'starter_pack' => [$this->errorMessage('not_allowed')],
            ]);
        }

        $kids = $this->kidsForFamily($user);
        if ($kids->isEmpty()) {
            throw ValidationException::withMessages([
                'starter_pack' => [$this->errorMessage('no_kids')],
            ]);
        }

        $locale = $this->locale();
        $pack = $this->resolvePack($packId);
        $createdGoals = 0;
        $createdAwards = 0;
        $now = now();

        DB::transaction(function () use ($user, $kids, $pack, $locale, $now, &$createdGoals, &$createdAwards) {
            foreach ($kids as $kid) {
                foreach ($pack['goals'] as $goal) {
                    $created = Goal::query()->firstOrCreate(
                        [
                            'family_id' => $user->family_id,
                            'child_id' => $kid->id,
                            'title' => $this->pick($goal['title'], $locale),
                        ],
                        [
                            'created_by' => $user->id,
                            'description' => $goal['description'] ? $this->pick($goal['description'], $locale) : null,
                            'target_lemo' => $goal['target_lemo'],
                            'status' => 'active',
                            'approved_at' => $now,
                        ],
                    );

                    if ($created->wasRecentlyCreated) {
                        $createdGoals++;
                    }
                }
            }

            foreach ($pack['awards'] as $award) {
                $created = Award::query()->firstOrCreate(
                    [
                        'family_id' => $user->family_id,
                        'title' => $this->pick($award['title'], $locale),
                    ],
                    [
                        'description' => $award['description'] ? $this->pick($award['description'], $locale) : null,
                        'price_lemo' => $award['price_lemo'],
                        'created_by' => $user->id,
                    ],
                );

                if ($created->wasRecentlyCreated) {
                    $createdAwards++;
                }
            }
        });

        return [
            'title' => $this->pick($pack['title'], $locale),
            'created_goals' => $createdGoals,
            'created_awards' => $createdAwards,
            'success_message' => $this->successMessage($pack, $locale),
        ];
    }

    private function resolvePack(string $packId): array
    {
        $definitions = $this->definitions();
        if (! isset($definitions[$packId])) {
            throw ValidationException::withMessages([
                'starter_pack' => [$this->errorMessage('invalid_pack')],
            ]);
        }

        return $definitions[$packId];
    }

    private function kidsForFamily(User $user): Collection
    {
        return User::query()
            ->where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->orderBy('name')
            ->get(['id']);
    }

    private function locale(): string
    {
        return in_array(app()->getLocale(), ['lt', 'de'], true) ? app()->getLocale() : 'en';
    }

    private function pick(array $translations, string $locale): string
    {
        return (string) ($translations[$locale] ?? $translations['en'] ?? reset($translations) ?? '');
    }

    private function scopeLabel(string $locale): string
    {
        return $this->pick([
            'en' => 'Adds goals for every kid in your family.',
            'lt' => 'Prideda tikslus kiekvienam jūsų šeimos vaikui.',
            'de' => 'Fügt Ziele für jedes Kind in eurer Familie hinzu.',
        ], $locale);
    }

    private function successMessage(array $pack, string $locale): string
    {
        return match ($locale) {
            'lt' => sprintf('%s paruoštas.', $this->pick($pack['title'], $locale)),
            'de' => sprintf('%s ist bereit.', $this->pick($pack['title'], $locale)),
            default => sprintf('%s is ready.', $this->pick($pack['title'], $locale)),
        };
    }

    private function errorMessage(string $type): string
    {
        $locale = $this->locale();

        return match ($type) {
            'no_kids' => $this->pick([
                'en' => 'Add your first child before installing a starter pack.',
                'lt' => 'Prieš diegdami starter pack pridėkite pirmą vaiką.',
                'de' => 'Fügt zuerst ein Kind hinzu, bevor ihr ein Starter-Pack installiert.',
            ], $locale),
            'not_allowed' => $this->pick([
                'en' => 'Only parents can install starter packs.',
                'lt' => 'Starter pack gali įdiegti tik tėvai.',
                'de' => 'Starter-Packs können nur Eltern installieren.',
            ], $locale),
            default => $this->pick([
                'en' => 'Could not install this starter pack.',
                'lt' => 'Nepavyko įdiegti šio starter pack.',
                'de' => 'Dieses Starter-Pack konnte nicht installiert werden.',
            ], $locale),
        };
    }

    /**
     * A handful of rewards any family can start with, cheapest first.
     *
     * Used when a parent skips onboarding: goals without anything to spend Lemo
     * on leave the product unable to do the one thing it promises.
     *
     * @return array<int, array{title: string, price_lemo: int}>
     */
    public function defaultAwardsFor(string $locale, int $limit = 3): array
    {
        $awards = [];

        foreach ($this->definitions() as $pack) {
            foreach ($pack['awards'] as $award) {
                $awards[] = [
                    'title' => $this->pick($award['title'], $locale),
                    'price_lemo' => (int) $award['price_lemo'],
                ];
            }
        }

        usort($awards, fn (array $a, array $b) => $a['price_lemo'] <=> $b['price_lemo']);

        return array_slice(array_values(collect($awards)->unique('title')->all()), 0, $limit);
    }

    private function definitions(): array
    {
        return [
            'calm_mornings' => [
                'title' => [
                    'en' => 'Calm Mornings',
                    'lt' => 'Ramesni rytai',
                    'de' => 'Ruhige Morgen',
                ],
                'lead' => [
                    'en' => 'A quick reset for smoother mornings before school.',
                    'lt' => 'Greitas startas ramesniems rytams prieš mokyklą.',
                    'de' => 'Ein schneller Start für ruhigere Morgen vor der Schule.',
                ],
                'age' => [
                    'en' => 'Best for ages 5-10',
                    'lt' => 'Geriausia 5-10 m.',
                    'de' => 'Am besten für 5-10 Jahre',
                ],
                'goals' => [
                    ['title' => ['en' => 'Get up on time', 'lt' => 'Atsikelti laiku', 'de' => 'Pünktlich aufstehen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Make the bed', 'lt' => 'Pasikloti lovą', 'de' => 'Das Bett machen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Brush teeth', 'lt' => 'Išsivalyti dantis', 'de' => 'Zähne putzen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Get dressed without reminders', 'lt' => 'Apsirengti be priminimo', 'de' => 'Sich ohne Erinnerungen anziehen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Pack the school bag', 'lt' => 'Susidėti kuprinę', 'de' => 'Die Schultasche packen'], 'description' => null, 'target_lemo' => 5],
                ],
                'awards' => [
                    ['title' => ['en' => '15 minutes of extra screen time', 'lt' => '15 min. papildomo ekrano laiko', 'de' => '15 Minuten extra Bildschirmzeit'], 'description' => null, 'price_lemo' => 10],
                    ['title' => ['en' => 'Choose breakfast', 'lt' => 'Pasirinkti pusryčius', 'de' => 'Frühstück auswählen'], 'description' => null, 'price_lemo' => 12],
                    ['title' => ['en' => 'Pick the movie night movie', 'lt' => 'Išrinkti filmą filmų vakarui', 'de' => 'Den Filmabend-Film aussuchen'], 'description' => null, 'price_lemo' => 18],
                ],
            ],
            'helpful_at_home' => [
                'title' => [
                    'en' => 'Helpful at Home',
                    'lt' => 'Pagalba namuose',
                    'de' => 'Hilfreich zu Hause',
                ],
                'lead' => [
                    'en' => 'Simple home tasks that quickly turn into a routine.',
                    'lt' => 'Paprasti namų darbai, kurie greitai tampa rutina.',
                    'de' => 'Einfache Aufgaben zu Hause, die schnell zur Routine werden.',
                ],
                'age' => [
                    'en' => 'Best for ages 6-12',
                    'lt' => 'Geriausia 6-12 m.',
                    'de' => 'Am besten für 6-12 Jahre',
                ],
                'goals' => [
                    ['title' => ['en' => 'Set the table', 'lt' => 'Padengti stalą', 'de' => 'Den Tisch decken'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Empty the dishwasher', 'lt' => 'Ištuštinti indaplovę', 'de' => 'Die Spülmaschine ausräumen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Feed the pet', 'lt' => 'Pamaitinti augintinį', 'de' => 'Das Haustier füttern'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Take out the trash', 'lt' => 'Išnešti šiukšles', 'de' => 'Den Müll rausbringen'], 'description' => null, 'target_lemo' => 6],
                    ['title' => ['en' => 'Help fold the laundry', 'lt' => 'Padėti sulankstyti skalbinius', 'de' => 'Beim Wäschefalten helfen'], 'description' => null, 'target_lemo' => 6],
                ],
                'awards' => [
                    ['title' => ['en' => 'Choose dessert', 'lt' => 'Pasirinkti desertą', 'de' => 'Dessert auswählen'], 'description' => null, 'price_lemo' => 10],
                    ['title' => ['en' => 'Choose the music in the car', 'lt' => 'Pasirinkti muziką automobilyje', 'de' => 'Die Musik im Auto auswählen'], 'description' => null, 'price_lemo' => 12],
                    ['title' => ['en' => 'Small savings reward', 'lt' => 'Mažas taupymo prizas', 'de' => 'Kleine Sparbelohnung'], 'description' => null, 'price_lemo' => 20],
                ],
            ],
            'homework_flow' => [
                'title' => [
                    'en' => 'Homework Flow',
                    'lt' => 'Namų darbų ritmas',
                    'de' => 'Hausaufgaben-Flow',
                ],
                'lead' => [
                    'en' => 'A smoother after-school routine with quick wins built in.',
                    'lt' => 'Sklandesnė popamokinė rutina su greitais mažais laimėjimais.',
                    'de' => 'Eine ruhigere Nachmittagsroutine mit schnellen Erfolgen.',
                ],
                'age' => [
                    'en' => 'Best for ages 7-14',
                    'lt' => 'Geriausia 7-14 m.',
                    'de' => 'Am besten für 7-14 Jahre',
                ],
                'goals' => [
                    ['title' => ['en' => 'Start homework on time', 'lt' => 'Pradėti namų darbus laiku', 'de' => 'Hausaufgaben pünktlich beginnen'], 'description' => null, 'target_lemo' => 6],
                    ['title' => ['en' => 'Finish the math task', 'lt' => 'Baigti matematikos užduotį', 'de' => 'Die Matheaufgabe abschließen'], 'description' => null, 'target_lemo' => 6],
                    ['title' => ['en' => 'Read for 15 minutes', 'lt' => 'Skaityti 15 min.', 'de' => '15 Minuten lesen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Tidy the homework space', 'lt' => 'Susitvarkyti darbo vietą', 'de' => 'Den Arbeitsplatz aufräumen'], 'description' => null, 'target_lemo' => 5],
                    ['title' => ['en' => 'Pack up for tomorrow', 'lt' => 'Pasiruošti rytojui', 'de' => 'Für morgen vorbereiten'], 'description' => null, 'target_lemo' => 6],
                ],
                'awards' => [
                    ['title' => ['en' => 'Choose dessert', 'lt' => 'Pasirinkti desertą', 'de' => 'Dessert auswählen'], 'description' => null, 'price_lemo' => 10],
                    ['title' => ['en' => '20 minutes of game time', 'lt' => '20 min. žaidimų laiko', 'de' => '20 Minuten Spielzeit'], 'description' => null, 'price_lemo' => 14],
                    ['title' => ['en' => 'Choose the family activity', 'lt' => 'Pasirinkti šeimos veiklą', 'de' => 'Die Familienaktivität auswählen'], 'description' => null, 'price_lemo' => 18],
                ],
            ],
        ];
    }
}

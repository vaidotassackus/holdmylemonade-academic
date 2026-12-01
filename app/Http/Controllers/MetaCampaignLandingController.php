<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MetaCampaignLandingController extends Controller
{
    public function show(Request $request, string $locale, string $slug): Response
    {
        $campaign = $this->findCampaign($locale, $slug);

        abort_if(! $campaign, 404);

        $baseUrl = rtrim((string) config('app.url'), '/');
        $canonical = $this->localizedUrl($campaign['id'], $locale, $baseUrl);

        return Inertia::render('Marketing/MetaCampaign', [
            'campaign' => [
                ...$campaign['content'][$locale],
                'id' => $campaign['id'],
                'angle' => $campaign['angle'],
                'locale' => $locale,
                // Internal navigation must not replace the visitor's original marketing touch.
                'registerUrl' => '/register?locale='.$locale,
                'demoUrl' => '/demo/start/parent?locale='.$locale,
                'appStoreUrl' => 'https://apps.apple.com/lt/app/hold-my-lemonade/id6755819137',
                'googlePlayUrl' => 'https://play.google.com/store/apps/details?id=com.holdmylemonade.app',
            ],
            'seo' => [
                'locale' => $locale,
                'pageKey' => 'meta-'.$campaign['id'],
                'canonical' => $canonical,
                'alternates' => [
                    'en' => $this->localizedUrl($campaign['id'], 'en', $baseUrl),
                    'lt' => $this->localizedUrl($campaign['id'], 'lt', $baseUrl),
                    'de' => $this->localizedUrl($campaign['id'], 'de', $baseUrl),
                    'x-default' => $this->localizedUrl($campaign['id'], 'en', $baseUrl),
                ],
            ],
        ]);
    }

    private function findCampaign(string $locale, string $slug): ?array
    {
        foreach ($this->campaigns() as $campaign) {
            if (($campaign['slugs'][$locale] ?? null) === $slug) {
                return $campaign;
            }
        }

        return null;
    }

    private function localizedUrl(string $campaignId, string $locale, string $baseUrl): string
    {
        $campaign = $this->campaigns()[$campaignId];
        $prefix = $locale === 'en' ? '' : "/{$locale}";

        return $baseUrl.$prefix.'/meta/'.$campaign['slugs'][$locale];
    }

    private function campaigns(): array
    {
        return [
            'stop-nagging' => [
                'id' => 'stop-nagging',
                'angle' => 'stop_nagging',
                'slugs' => [
                    'en' => 'stop-nagging',
                    'lt' => 'maziau-kartojimo',
                    'de' => 'weniger-erinnern',
                ],
                'content' => [
                    'en' => [
                        'metaTitle' => 'Less nagging, clearer tasks | Hold My Lemonade',
                        'metaDescription' => 'A family goals and rewards app that turns chores into visible wins kids can track themselves.',
                        'eyebrow' => 'For everyday family tasks',
                        'title' => 'When repeating yourself stops working, make the next step visible.',
                        'lead' => 'Hold My Lemonade gives kids a clear task list, Lemo points for completed goals, and a parent-approved reward shop.',
                        'proof' => 'Start with one child, one goal, and one small reward.',
                        'primaryCta' => 'Start free',
                        'secondaryCta' => 'Try demo',
                        'flowTitle' => 'The first family flow',
                        'steps' => [
                            ['label' => 'Goal', 'title' => 'Create a clear task', 'body' => 'Set what needs to happen and how many Lemo it is worth.'],
                            ['label' => 'Progress', 'title' => 'Kid marks it done', 'body' => 'The task moves from a reminder into something the child can finish.'],
                            ['label' => 'Praise', 'title' => 'Celebrate the win', 'body' => 'The child earns Lemo on completion, and a parent can send praise.'],
                        ],
                        'screenTitle' => 'Today in the family',
                        'goalTitle' => 'Clean the room',
                        'goalMeta' => 'Active goal: 10 Lemo',
                        'rewardTitle' => 'Ice cream after school',
                        'rewardMeta' => 'Reward shop: 50 Lemo',
                        'streakTitle' => '12 day streak',
                        'streakMeta' => 'One goal completed today',
                        'outcomeTitle' => 'Useful for',
                        'outcomes' => ['Room cleanup', 'Homework start', 'Morning routine', 'Evening reset'],
                    ],
                    'lt' => [
                        'metaTitle' => 'Mažiau kartojimo, aiškesnės užduotys | Hold My Lemonade',
                        'metaDescription' => 'Šeimos tikslų ir atlygių programėlė, kuri paverčia pareigas matomais vaikų pasiekimais.',
                        'eyebrow' => 'Kasdienėms šeimos pareigoms',
                        'title' => 'Kai kartojimas nebeveikia, padarykite kitą žingsnį matomą.',
                        'lead' => 'Hold My Lemonade duoda vaikui aiškų tikslų sąrašą, Lemo taškus už atlikimą ir tėvų patvirtintą apdovanojimų parduotuvę.',
                        'proof' => 'Pradėkite nuo vieno vaiko, vieno tikslo ir vieno mažo atlygio.',
                        'primaryCta' => 'Pradėti nemokamai',
                        'secondaryCta' => 'Išbandyti demo',
                        'flowTitle' => 'Pirmas šeimos flow',
                        'steps' => [
                            ['label' => 'Tikslas', 'title' => 'Sukurkite aiškią užduotį', 'body' => 'Nustatykite, ką reikia padaryti ir kiek Lemo tai verta.'],
                            ['label' => 'Progresas', 'title' => 'Vaikas pažymi atlikimą', 'body' => 'Užduotis tampa ne priminimu, o konkrečiu dalyku, kurį vaikas gali užbaigti.'],
                            ['label' => 'Pagyrimas', 'title' => 'Pastebėkite pastangą', 'body' => 'Vaikas už atlikimą iškart gauna Lemo, o tėvai gali jį pagirti.'],
                        ],
                        'screenTitle' => 'Šiandien šeimoje',
                        'goalTitle' => 'Susitvarkyti kambarį',
                        'goalMeta' => 'Aktyvus tikslas: 10 Lemo',
                        'rewardTitle' => 'Ledai po mokyklos',
                        'rewardMeta' => 'Apdovanojimai: 50 Lemo',
                        'streakTitle' => '12 dienų serija',
                        'streakMeta' => 'Šiandien atliktas vienas tikslas',
                        'outcomeTitle' => 'Tinka kai reikia',
                        'outcomes' => ['Kambario tvarkos', 'Namų darbų starto', 'Ryto rutinos', 'Vakaro susitvarkymo'],
                    ],
                    'de' => [
                        'metaTitle' => 'Weniger Erinnern, klarere Aufgaben | Hold My Lemonade',
                        'metaDescription' => 'Eine Familien-App fur Ziele und Belohnungen, die Aufgaben in sichtbare Fortschritte verwandelt.',
                        'eyebrow' => 'Fur alltagliche Familienaufgaben',
                        'title' => 'Wenn Erinnern nicht mehr hilft, machen Sie den nachsten Schritt sichtbar.',
                        'lead' => 'Hold My Lemonade gibt Kindern klare Ziele, Lemo-Punkte und einen von Eltern kontrollierten Belohnungsshop.',
                        'proof' => 'Starten Sie mit einem Kind, einem Ziel und einer kleinen Belohnung.',
                        'primaryCta' => 'Kostenlos starten',
                        'secondaryCta' => 'Demo testen',
                        'flowTitle' => 'Der erste Familienablauf',
                        'steps' => [
                            ['label' => 'Ziel', 'title' => 'Klare Aufgabe erstellen', 'body' => 'Legen Sie fest, was erledigt werden soll und wie viele Lemo es wert ist.'],
                            ['label' => 'Fortschritt', 'title' => 'Kind markiert erledigt', 'body' => 'Die Aufgabe wird zu einem sichtbaren Schritt, den das Kind abschliessen kann.'],
                            ['label' => 'Lob', 'title' => 'Erfolg feiern', 'body' => 'Das Kind erhalt Lemo sofort und die Eltern konnen es loben.'],
                        ],
                        'screenTitle' => 'Heute in der Familie',
                        'goalTitle' => 'Zimmer aufraumen',
                        'goalMeta' => 'Aktives Ziel: 10 Lemo',
                        'rewardTitle' => 'Eis nach der Schule',
                        'rewardMeta' => 'Belohnungsshop: 50 Lemo',
                        'streakTitle' => '12-Tage-Serie',
                        'streakMeta' => 'Heute ein Ziel erledigt',
                        'outcomeTitle' => 'Gut fur',
                        'outcomes' => ['Zimmerordnung', 'Hausaufgabenstart', 'Morgenroutine', 'Abendroutine'],
                    ],
                ],
            ],
            'morning-routine' => [
                'id' => 'morning-routine',
                'angle' => 'morning_routine',
                'slugs' => [
                    'en' => 'morning-routine',
                    'lt' => 'ryto-rutina',
                    'de' => 'morgenroutine',
                ],
                'content' => [
                    'en' => [
                        'metaTitle' => 'Morning routine for kids | Hold My Lemonade',
                        'metaDescription' => 'Turn the school morning into a short goal list children can follow themselves.',
                        'eyebrow' => 'For calmer school mornings',
                        'title' => 'A morning list kids can see before you need to repeat it.',
                        'lead' => 'Create three or four repeatable goals, let your child check them off, and keep rewards small enough to build a habit.',
                        'proof' => 'Built for realistic weekday routines.',
                        'primaryCta' => 'Build your first routine',
                        'secondaryCta' => 'Try demo',
                        'flowTitle' => 'A simple morning flow',
                        'steps' => [
                            ['label' => 'Prepare', 'title' => 'Pick the morning steps', 'body' => 'Wake up, brush teeth, get dressed, pack the bag.'],
                            ['label' => 'Repeat', 'title' => 'Keep the same structure', 'body' => 'Small goals repeat until the routine becomes familiar.'],
                            ['label' => 'Praise', 'title' => 'Recognize the effort', 'body' => 'Completed steps earn Lemo immediately, and parents can send praise.'],
                        ],
                        'screenTitle' => 'School morning',
                        'goalTitle' => 'Pack the school bag',
                        'goalMeta' => 'Morning goal: 5 Lemo',
                        'rewardTitle' => 'Choose breakfast music',
                        'rewardMeta' => 'Small reward: 20 Lemo',
                        'streakTitle' => '7 calm mornings',
                        'streakMeta' => 'Routine streak active',
                        'outcomeTitle' => 'Best for',
                        'outcomes' => ['School mornings', 'Bag packing', 'Getting dressed', 'No-screen breakfast'],
                    ],
                    'lt' => [
                        'metaTitle' => 'Ryto rutina vaikams | Hold My Lemonade',
                        'metaDescription' => 'Paverskite mokyklos rytą trumpu tikslų sąrašu, kurį vaikas gali sekti pats.',
                        'eyebrow' => 'Ramesniems mokyklos rytams',
                        'title' => 'Ryto sąrašas, kurį vaikas pamato anksčiau nei išgirsta priminimą.',
                        'lead' => 'Sukurkite 3-4 pasikartojančius tikslus, leiskite vaikui juos žymėti ir laikykite atlygius mažus, kad formuotųsi įprotis.',
                        'proof' => 'Sukurta realioms darbo dienų rutinoms.',
                        'primaryCta' => 'Sukurti pirmą rutiną',
                        'secondaryCta' => 'Išbandyti demo',
                        'flowTitle' => 'Paprastas ryto flow',
                        'steps' => [
                            ['label' => 'Pasiruošti', 'title' => 'Parinkite ryto žingsnius', 'body' => 'Atsikelti, išsivalyti dantis, apsirengti, susidėti kuprinę.'],
                            ['label' => 'Kartoti', 'title' => 'Laikykite tą pačią struktūrą', 'body' => 'Maži tikslai kartojasi, kol rutina tampa pažįstama.'],
                            ['label' => 'Pagirti', 'title' => 'Pastebėkite pastangą', 'body' => 'Atliktas žingsnis iškart uždirba Lemo, o tėvai gali vaiką pagirti.'],
                        ],
                        'screenTitle' => 'Mokyklos rytas',
                        'goalTitle' => 'Susidėti kuprinę',
                        'goalMeta' => 'Ryto tikslas: 5 Lemo',
                        'rewardTitle' => 'Pasirinkti pusryčių muziką',
                        'rewardMeta' => 'Mažas atlygis: 20 Lemo',
                        'streakTitle' => '7 ramūs rytai',
                        'streakMeta' => 'Rutinos serija aktyvi',
                        'outcomeTitle' => 'Geriausiai tinka',
                        'outcomes' => ['Mokyklos rytams', 'Kuprinės pasiruošimui', 'Apsirengimui', 'Pusryčiams be ekranų'],
                    ],
                    'de' => [
                        'metaTitle' => 'Morgenroutine fur Kinder | Hold My Lemonade',
                        'metaDescription' => 'Machen Sie den Schulmorgen zu einer kurzen Zielliste, die Kinder selbst verfolgen konnen.',
                        'eyebrow' => 'Fur ruhigere Schulmorgen',
                        'title' => 'Eine Morgenliste, die Kinder sehen, bevor Sie erinnern mussen.',
                        'lead' => 'Erstellen Sie drei oder vier wiederkehrende Ziele, die Ihr Kind abhaken kann.',
                        'proof' => 'Fur realistische Wochentagsroutinen gebaut.',
                        'primaryCta' => 'Erste Routine erstellen',
                        'secondaryCta' => 'Demo testen',
                        'flowTitle' => 'Ein einfacher Morgenablauf',
                        'steps' => [
                            ['label' => 'Planen', 'title' => 'Morgenschritte wahlen', 'body' => 'Aufstehen, Zahne putzen, anziehen, Schultasche packen.'],
                            ['label' => 'Wiederholen', 'title' => 'Gleiche Struktur behalten', 'body' => 'Kleine Ziele wiederholen sich, bis die Routine vertraut ist.'],
                            ['label' => 'Loben', 'title' => 'Anstrengung anerkennen', 'body' => 'Erledigte Schritte bringen sofort Lemo und Eltern konnen das Kind loben.'],
                        ],
                        'screenTitle' => 'Schulmorgen',
                        'goalTitle' => 'Schultasche packen',
                        'goalMeta' => 'Morgenziel: 5 Lemo',
                        'rewardTitle' => 'Fruhstucksmusik wahlen',
                        'rewardMeta' => 'Kleine Belohnung: 20 Lemo',
                        'streakTitle' => '7 ruhige Morgen',
                        'streakMeta' => 'Routine-Serie aktiv',
                        'outcomeTitle' => 'Am besten fur',
                        'outcomes' => ['Schulmorgen', 'Schultasche', 'Anziehen', 'Fruhstuck ohne Bildschirm'],
                    ],
                ],
            ],
            'lemo-rewards' => [
                'id' => 'lemo-rewards',
                'angle' => 'lemo_rewards',
                'slugs' => [
                    'en' => 'lemo-rewards',
                    'lt' => 'lemo-atlygiai',
                    'de' => 'lemo-belohnungen',
                ],
                'content' => [
                    'en' => [
                        'metaTitle' => 'Rewards kids can earn, parents control | Hold My Lemonade',
                        'metaDescription' => 'Use Lemo points to connect completed goals with parent-approved rewards.',
                        'eyebrow' => 'A reward shop for your family',
                        'title' => 'Rewards work better when everyone sees the same rules.',
                        'lead' => 'Kids earn Lemo for active goals and choose rewards from the shop you create.',
                        'proof' => 'No ads, no social feed, just your family reward system.',
                        'primaryCta' => 'Create reward shop',
                        'secondaryCta' => 'Try demo',
                        'flowTitle' => 'From effort to reward',
                        'steps' => [
                            ['label' => 'Earn', 'title' => 'Complete goals', 'body' => 'Lemo is earned as soon as an active goal is completed.'],
                            ['label' => 'Save', 'title' => 'Watch the balance grow', 'body' => 'Kids can decide between a small reward now or a bigger one later.'],
                            ['label' => 'Redeem', 'title' => 'Parent approves the reward', 'body' => 'The reward becomes real only after parent confirmation.'],
                        ],
                        'screenTitle' => 'Reward shop',
                        'goalTitle' => 'Read 20 minutes',
                        'goalMeta' => 'Learning goal: 10 Lemo',
                        'rewardTitle' => 'Family movie night',
                        'rewardMeta' => 'Reward: 100 Lemo',
                        'streakTitle' => 'Saving toward a bigger reward',
                        'streakMeta' => 'Balance keeps the goal visible',
                        'outcomeTitle' => 'Reward ideas',
                        'outcomes' => ['Ice cream', 'Park trip', 'Movie night', 'Extra game time'],
                    ],
                    'lt' => [
                        'metaTitle' => 'Atlygiai, kuriuos vaikai uždirba, o tėvai kontroliuoja | Hold My Lemonade',
                        'metaDescription' => 'Lemo taškai sujungia atliktus tikslus su tėvų patvirtintais apdovanojimais.',
                        'eyebrow' => 'Šeimos apdovanojimų parduotuvė',
                        'title' => 'Atlygiai veikia geriau, kai visi mato tas pačias taisykles.',
                        'lead' => 'Vaikai uždirba Lemo už aktyvius tikslus ir renkasi atlygius iš jūsų sukurtos parduotuvės.',
                        'proof' => 'Be reklamų, be socialinio srauto, tik jūsų šeimos atlygio sistema.',
                        'primaryCta' => 'Sukurti atlygių parduotuvę',
                        'secondaryCta' => 'Išbandyti demo',
                        'flowTitle' => 'Nuo pastangos iki atlygio',
                        'steps' => [
                            ['label' => 'Uždirbti', 'title' => 'Atlikti tikslus', 'body' => 'Lemo gaunami iškart atlikus aktyvų tikslą.'],
                            ['label' => 'Kaupti', 'title' => 'Matyti augantį balansą', 'body' => 'Vaikas renkasi: mažas atlygis dabar ar didesnis vėliau.'],
                            ['label' => 'Išsipirkti', 'title' => 'Tėvai patvirtina atlygį', 'body' => 'Atlygis tampa realus tik po tėvų patvirtinimo.'],
                        ],
                        'screenTitle' => 'Apdovanojimų parduotuvė',
                        'goalTitle' => 'Skaityti 20 minučių',
                        'goalMeta' => 'Mokymosi tikslas: 10 Lemo',
                        'rewardTitle' => 'Šeimos kino vakaras',
                        'rewardMeta' => 'Atlygis: 100 Lemo',
                        'streakTitle' => 'Taupymas didesniam atlygiui',
                        'streakMeta' => 'Balansas palaiko tikslą matomą',
                        'outcomeTitle' => 'Atlygių idėjos',
                        'outcomes' => ['Ledai', 'Išvyka į parką', 'Kino vakaras', 'Papildomas žaidimų laikas'],
                    ],
                    'de' => [
                        'metaTitle' => 'Belohnungen, die Kinder verdienen und Eltern steuern | Hold My Lemonade',
                        'metaDescription' => 'Lemo-Punkte verbinden erledigte Ziele mit elternbestatigten Belohnungen.',
                        'eyebrow' => 'Ein Belohnungsshop fur Ihre Familie',
                        'title' => 'Belohnungen funktionieren besser, wenn alle die gleichen Regeln sehen.',
                        'lead' => 'Kinder verdienen Lemo fur aktive Ziele und wahlen Belohnungen aus Ihrem Familienshop.',
                        'proof' => 'Keine Werbung, kein Social Feed, nur Ihr Familiensystem.',
                        'primaryCta' => 'Belohnungsshop erstellen',
                        'secondaryCta' => 'Demo testen',
                        'flowTitle' => 'Von Anstrengung zur Belohnung',
                        'steps' => [
                            ['label' => 'Verdienen', 'title' => 'Ziele erledigen', 'body' => 'Lemo werden sofort nach Abschluss eines aktiven Ziels vergeben.'],
                            ['label' => 'Sparen', 'title' => 'Guthaben wachsen sehen', 'body' => 'Kinder entscheiden zwischen kleiner Belohnung jetzt oder grosser spater.'],
                            ['label' => 'Einlosen', 'title' => 'Eltern bestatigen', 'body' => 'Die Belohnung wird erst nach Elternbestatigung real.'],
                        ],
                        'screenTitle' => 'Belohnungsshop',
                        'goalTitle' => '20 Minuten lesen',
                        'goalMeta' => 'Lernziel: 10 Lemo',
                        'rewardTitle' => 'Familienfilmabend',
                        'rewardMeta' => 'Belohnung: 100 Lemo',
                        'streakTitle' => 'Sparen fur eine grosse Belohnung',
                        'streakMeta' => 'Das Guthaben halt das Ziel sichtbar',
                        'outcomeTitle' => 'Belohnungsideen',
                        'outcomes' => ['Eis', 'Parkausflug', 'Filmabend', 'Extra Spielzeit'],
                    ],
                ],
            ],
            'money-skills' => [
                'id' => 'money-skills',
                'angle' => 'money_skills',
                'slugs' => [
                    'en' => 'money-skills',
                    'lt' => 'finansinis-ugdymas',
                    'de' => 'geldkompetenz',
                ],
                'content' => [
                    'en' => [
                        'metaTitle' => 'Money skills without giving kids a card | Hold My Lemonade',
                        'metaDescription' => 'Teach earning, saving, and delayed gratification with Lemo points in a parent-controlled family app.',
                        'eyebrow' => 'Financial habits without real spending',
                        'title' => 'Teach the logic of earning and saving before real money is involved.',
                        'lead' => 'Lemo is not cash. It is a safe family point system where children learn effort, balance, choice, and delayed rewards.',
                        'proof' => 'A practical first step before allowance apps and cards.',
                        'primaryCta' => 'Start with Lemo',
                        'secondaryCta' => 'Try demo',
                        'flowTitle' => 'A safe money-skills loop',
                        'steps' => [
                            ['label' => 'Earn', 'title' => 'Effort creates points', 'body' => 'Completed goals become visible Lemo in the child balance.'],
                            ['label' => 'Choose', 'title' => 'Spend now or save', 'body' => 'Small rewards compete with larger rewards later.'],
                            ['label' => 'Reflect', 'title' => 'Talk about the choice', 'body' => 'Parents can use the app as a simple conversation starter.'],
                        ],
                        'screenTitle' => 'Lemo balance',
                        'goalTitle' => 'Help prepare dinner',
                        'goalMeta' => 'Life skill: 15 Lemo',
                        'rewardTitle' => 'Bigger weekend activity',
                        'rewardMeta' => 'Savings goal: 200 Lemo',
                        'streakTitle' => 'Progress toward the reward',
                        'streakMeta' => 'Saving is visible every day',
                        'outcomeTitle' => 'Teaches',
                        'outcomes' => ['Earning', 'Saving', 'Planning', 'Delayed rewards'],
                    ],
                    'lt' => [
                        'metaTitle' => 'Finansinis ugdymas be vaiko kortelės | Hold My Lemonade',
                        'metaDescription' => 'Mokykite uždirbimo, kaupimo ir atidėto atlygio su Lemo taškais tėvų valdomoje šeimos programėlėje.',
                        'eyebrow' => 'Finansiniai įpročiai be tikro išleidimo',
                        'title' => 'Mokykite uždirbimo ir kaupimo logikos dar prieš tikrus pinigus.',
                        'lead' => 'Lemo nėra pinigai. Tai saugi šeimos taškų sistema, kur vaikas mokosi pastangos, balanso, pasirinkimo ir atidėto atlygio.',
                        'proof' => 'Praktiškas pirmas žingsnis prieš kišenpinigių programėles ir korteles.',
                        'primaryCta' => 'Pradėti su Lemo',
                        'secondaryCta' => 'Išbandyti demo',
                        'flowTitle' => 'Saugus finansinio ugdymo ciklas',
                        'steps' => [
                            ['label' => 'Uždirbti', 'title' => 'Pastanga sukuria taškus', 'body' => 'Atlikti tikslai tampa matomais Lemo vaiko balanse.'],
                            ['label' => 'Pasirinkti', 'title' => 'Išleisti dabar ar kaupti', 'body' => 'Maži atlygiai konkuruoja su didesniais atlygiais vėliau.'],
                            ['label' => 'Aptarti', 'title' => 'Kalbėtis apie pasirinkimą', 'body' => 'Tėvai gali naudoti programėlę kaip paprastą pokalbio pradžią.'],
                        ],
                        'screenTitle' => 'Lemo balansas',
                        'goalTitle' => 'Padėti ruošti vakarienę',
                        'goalMeta' => 'Gyvenimo įgūdis: 15 Lemo',
                        'rewardTitle' => 'Didesnė savaitgalio veikla',
                        'rewardMeta' => 'Taupymo tikslas: 200 Lemo',
                        'streakTitle' => 'Progresas link atlygio',
                        'streakMeta' => 'Taupymas matomas kiekvieną dieną',
                        'outcomeTitle' => 'Moko',
                        'outcomes' => ['Uždirbimo', 'Kaupimo', 'Planavimo', 'Atidėto atlygio'],
                    ],
                    'de' => [
                        'metaTitle' => 'Geldkompetenz ohne Kinderkarte | Hold My Lemonade',
                        'metaDescription' => 'Vermitteln Sie Verdienen, Sparen und Aufschub von Belohnungen mit Lemo-Punkten.',
                        'eyebrow' => 'Finanzielle Gewohnheiten ohne echtes Ausgeben',
                        'title' => 'Vermitteln Sie die Logik von Verdienen und Sparen, bevor echtes Geld im Spiel ist.',
                        'lead' => 'Lemo ist kein Bargeld. Es ist ein sicheres Familiensystem fur Punkte, Entscheidungen und spatere Belohnungen.',
                        'proof' => 'Ein praktischer erster Schritt vor Taschengeld-Apps und Karten.',
                        'primaryCta' => 'Mit Lemo starten',
                        'secondaryCta' => 'Demo testen',
                        'flowTitle' => 'Ein sicherer Lernkreislauf',
                        'steps' => [
                            ['label' => 'Verdienen', 'title' => 'Anstrengung schafft Punkte', 'body' => 'Erledigte Ziele werden als Lemo im Guthaben sichtbar.'],
                            ['label' => 'Wahlen', 'title' => 'Jetzt ausgeben oder sparen', 'body' => 'Kleine Belohnungen konkurrieren mit grosseren spater.'],
                            ['label' => 'Besprechen', 'title' => 'Uber die Wahl sprechen', 'body' => 'Eltern nutzen die App als einfachen Gesprachsanlass.'],
                        ],
                        'screenTitle' => 'Lemo-Guthaben',
                        'goalTitle' => 'Beim Abendessen helfen',
                        'goalMeta' => 'Lebenskompetenz: 15 Lemo',
                        'rewardTitle' => 'Grossere Wochenendaktivitat',
                        'rewardMeta' => 'Sparziel: 200 Lemo',
                        'streakTitle' => 'Fortschritt zur Belohnung',
                        'streakMeta' => 'Sparen bleibt taglich sichtbar',
                        'outcomeTitle' => 'Vermittelt',
                        'outcomes' => ['Verdienen', 'Sparen', 'Planen', 'Spatere Belohnung'],
                    ],
                ],
            ],
        ];
    }
}

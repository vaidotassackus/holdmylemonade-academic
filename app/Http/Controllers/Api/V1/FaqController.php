<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The web's FAQ page for the native app, in the request's language. The
 * texts live in the web's i18n files; the list of questions and their
 * categories mirrors resources/js/Pages/FAQ.vue.
 */
class FaqController extends Controller
{
    private const LOCALES = ['en', 'lt', 'de'];

    private const CATEGORIES = ['start', 'goals', 'lemo', 'awards', 'account'];

    private const QUESTIONS = [
        'addKid' => 'start',
        'inviteAdult' => 'start',
        'primaryAdult' => 'account',
        'getLemo' => 'lemo',
        'editGoals' => 'goals',
        'streaks' => 'goals',
        'redeemAwards' => 'awards',
        'completeGoal' => 'goals',
        'switchAccounts' => 'account',
        'badges' => 'goals',
        'deleteGoal' => 'goals',
        'notifications' => 'account',
        'changePassword' => 'account',
        'familyBalance' => 'lemo',
        'activityFeed' => 'start',
    ];

    public function __invoke(): JsonResponse
    {
        $locale = app()->getLocale();
        if (! in_array($locale, self::LOCALES, true)) {
            $locale = 'en';
        }

        $messages = json_decode((string) file_get_contents(resource_path("js/i18n/{$locale}.json")), true) ?: [];

        $categories = collect(self::CATEGORIES)
            ->map(fn (string $category) => [
                'id' => $category,
                'label' => (string) ($messages["faq.categories.{$category}"] ?? $category),
                'questions' => collect(self::QUESTIONS)
                    ->filter(fn (string $questionCategory) => $questionCategory === $category)
                    ->keys()
                    ->map(fn (string $key) => [
                        'id' => $key,
                        'title' => (string) ($messages["faq.q.{$key}.title"] ?? ''),
                        'body' => $this->markdown((string) ($messages["faq.q.{$key}.body"] ?? '')),
                    ])
                    ->filter(fn (array $question) => $question['title'] !== '' && $question['body'] !== '')
                    ->values(),
            ])
            ->filter(fn (array $category) => $category['questions']->isNotEmpty())
            ->values();

        return response()->json([
            'locale' => $locale,
            'categories' => $categories,
        ]);
    }

    /**
     * The web's answers use <b> for the names of buttons; the app renders
     * Markdown, so bold becomes ** and any other tag is dropped.
     */
    private function markdown(string $html): string
    {
        $text = (string) preg_replace('/<\/?b>/i', '**', $html);

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));
    }
}

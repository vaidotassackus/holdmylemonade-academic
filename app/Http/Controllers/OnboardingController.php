<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\GoalsController;
use App\Http\Middleware\ParentOnly;
use App\Models\Award;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\GoalTemplate;
use App\Models\Referral;
use App\Models\User;
use App\Observers\FamilyGrowthObserver;
use App\Services\StarterPackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    /** The last wizard step: the first goal ticked off together (0 welcome, 1 child, 2 goal, 3 reward). */
    private const FIRST_WIN_STEP = 4;

    public function __construct()
    {
        $this->middleware(ParentOnly::class);
    }

    /**
     * Display the onboarding wizard.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // If user doesn't need onboarding, redirect to dashboard
        if (! $user->needsOnboarding()) {
            return redirect()->route('dashboard');
        }

        // Get existing children for this family
        $children = User::where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->orderByDesc('id')
            ->select('id', 'name', 'email', 'username')
            ->get();

        $goalTemplates = $this->onboardingGoalTemplates($user->family_id);
        $awardTemplates = $this->onboardingAwardTemplates();
        $latestGoal = $this->latestOnboardingGoal($user);
        $latestAward = Award::query()
            ->where('family_id', $user->family_id)
            ->where('created_by', $user->id)
            ->latest('id')
            ->first(['id', 'title', 'price_lemo']);
        $summaryChild = $latestGoal
            ? $children->firstWhere('id', $latestGoal->child_id)
            : $children->first();

        // Get user's role in family
        $familyMember = FamilyMember::where('family_id', $user->family_id)
            ->where('user_id', $user->id)
            ->first();

        // With a child, a goal and a reward in place only the first win is left,
        // wherever they were created (this wizard, the dashboard or an app).
        $maxReachableStep = $this->maxReachableOnboardingStep($user);
        $currentStep = $request->boolean('resume') || $maxReachableStep === self::FIRST_WIN_STEP
            ? $maxReachableStep
            : min((int) $user->onboarding_step, $maxReachableStep);

        return Inertia::render('Onboarding/Index', [
            'currentStep' => $currentStep,
            'children' => $children,
            'goalTemplates' => $goalTemplates,
            'awardTemplates' => $awardTemplates,
            'roleInFamily' => $familyMember?->role_in_family ?? 'other',
            'isGoogleUser' => ! empty($user->google_id),
            'justRegistered' => session('just_registered'), // 'email' or 'google' or null
            'wasReferred' => Referral::query()
                ->where('referred_family_id', $user->family_id)
                ->exists(),
            'completionSummary' => [
                'child_name' => $summaryChild?->name,
                'goal_id' => $latestGoal?->id,
                'goal_title' => $latestGoal?->title,
                'goal_target_lemo' => (int) ($latestGoal?->target_lemo ?? 0),
                'goal_status' => $latestGoal?->status,
                'award_id' => $latestAward?->id,
                'award_title' => $latestAward?->title,
                'award_price_lemo' => (int) ($latestAward?->price_lemo ?? 0),
            ],
            'starterPacks' => app(StarterPackService::class)->catalogFor($user),
        ]);
    }

    /**
     * Update the current onboarding step.
     */
    public function updateStep(Request $request): RedirectResponse
    {
        $request->validate([
            'step' => ['required', 'integer', 'min:0', 'max:5'],
        ]);

        $user = $request->user();
        $user->onboarding_step = min(
            $request->integer('step'),
            $this->maxReachableOnboardingStep($user),
        );
        $user->save();

        return back();
    }

    /**
     * Add a child during onboarding.
     */
    public function addChild(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'username' => ['nullable', 'string', 'max:255', 'unique:users,username'],
        ]);

        $user = $request->user();

        // Require at least one identifier
        if (empty($request->email) && empty($request->username)) {
            return back()->withErrors([
                'email' => __('family.validation.email_or_username_required'),
                'username' => __('family.validation.email_or_username_required'),
            ]);
        }

        // Create the child
        User::create([
            'name' => $request->name,
            'email' => $request->email ?: null,
            'username' => $request->username ?: null,
            'password' => Hash::make(Str::random(32)),
            'role' => 'kid',
            'family_id' => $user->family_id,
        ]);

        // Advance to next step
        $user->onboarding_step = $this->maxReachableOnboardingStep($user);
        $user->save();

        return back()->with('success', __('family.toast.childCreated'));
    }

    /**
     * Create a goal during onboarding.
     */
    public function createGoal(Request $request): RedirectResponse
    {
        $hasRoutineGoals = is_array($request->input('goals')) && count($request->input('goals')) > 0;
        $validated = $request->validate([
            'title' => [$hasRoutineGoals ? 'nullable' : 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'target_lemo' => [$hasRoutineGoals ? 'nullable' : 'required', 'integer', 'min:1'],
            'child_id' => ['required', 'exists:users,id'],
            'goals' => [$hasRoutineGoals ? 'required' : 'nullable', 'array', 'min:1', 'max:5'],
            'goals.*.title' => ['required', 'string', 'max:255'],
            'goals.*.description' => ['nullable', 'string', 'max:1000'],
            'goals.*.target_lemo' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $user = $request->user();

        // Verify the child belongs to this family
        $child = User::where('id', $validated['child_id'])
            ->where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->first();

        if (! $child) {
            return back()->withErrors(['child_id' => __('validation.selectChild')]);
        }

        $goals = $hasRoutineGoals
            ? $validated['goals']
            : [[
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'target_lemo' => $validated['target_lemo'],
            ]];

        DB::transaction(function () use ($goals, $user, $child) {
            foreach ($goals as $goal) {
                Goal::create([
                    'family_id' => $user->family_id,
                    'child_id' => $child->id,
                    'created_by' => $user->id,
                    'title' => $goal['title'],
                    'description' => $goal['description'] ?? null,
                    'target_lemo' => $goal['target_lemo'],
                    'status' => 'active',
                    'approved_at' => now(),
                ]);
            }
        });

        // Advance to next step
        $user->onboarding_step = $this->maxReachableOnboardingStep($user);
        $user->save();

        return back()->with('success', __('goals.toast.createdForChild'));
    }

    /**
     * Create an award during onboarding.
     */
    public function createAward(Request $request): RedirectResponse
    {
        $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_lemo' => ['required', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        if (! $this->hasOnboardingGoal($user)) {
            return redirect()->route('onboarding');
        }

        // Create the award
        Award::create([
            'family_id' => $user->family_id,
            'title' => $request->title,
            'description' => $request->description,
            'price_lemo' => $request->price_lemo,
            'created_by' => $user->id,
        ]);

        // One step is left: ticking the first goal off together, now or later.
        $user->onboarding_step = self::FIRST_WIN_STEP;
        $user->save();

        return redirect()->route('onboarding')->with('success', __('awards.parent.toast.created'));
    }

    /**
     * The parent and the child tick the first goal off together, on the parent's screen.
     *
     * It goes through the same completion as everywhere else, so the child gets the Lemo;
     * only the growth event differs (see FamilyGrowthObserver::asOnboardingFirstWin).
     */
    public function firstWin(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->needsOnboarding()) {
            return redirect()->route('dashboard');
        }

        $goal = $this->latestOnboardingGoal($user);

        if ($goal && $goal->status === Goal::STATUS_ACTIVE && $this->hasOnboardingAward($user)) {
            FamilyGrowthObserver::asOnboardingFirstWin(
                fn () => app(GoalsController::class)->complete($request, $goal)
            );
        }

        return redirect()->route('onboarding');
    }

    /**
     * Complete the onboarding process.
     */
    public function complete(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        if (! $this->hasOnboardingAward($user)) {
            // The native app asks after its own last step; without a
            // reward there is nothing to finish yet.
            if ($request->wantsJson()) {
                return response()->json(['completed' => false], 422);
            }

            return redirect()->route('onboarding');
        }

        $user->onboarding_completed_at = now();
        $user->onboarding_step = 5;
        $user->save();

        if ($request->wantsJson()) {
            return response()->json(['completed' => true]);
        }

        return redirect()->route('dashboard');
    }

    /**
     * Skip the onboarding process.
     */
    public function skip(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $user->onboarding_skipped_at = now();
        $user->save();

        $this->ensureFamilyHasAwards($user);

        if ($request->wantsJson()) {
            return response()->json(['skipped' => true]);
        }

        return redirect()->route('dashboard');
    }

    /**
     * Give a skipped family something to spend Lemo on.
     *
     * Completing onboarding already requires an award, but skipping bypassed that
     * check, and every family that skipped ended up with goals and no rewards.
     * A child then earns Lemo that buys nothing, which is the product failing at
     * the one thing it promises.
     */
    private function ensureFamilyHasAwards(User $user): void
    {
        if (! $user->family_id || Award::where('family_id', $user->family_id)->exists()) {
            return;
        }

        $locale = $user->last_locale ?? $user->family?->default_locale ?? config('app.locale');

        foreach (app(StarterPackService::class)->defaultAwardsFor($locale) as $award) {
            Award::create([
                'family_id' => $user->family_id,
                'title' => $award['title'],
                'price_lemo' => $award['price_lemo'],
                'created_by' => $user->id,
            ]);
        }
    }

    /**
     * Update the user's role in family during onboarding.
     */
    public function updateRole(Request $request): RedirectResponse
    {
        $request->validate([
            'role_in_family' => ['required', 'in:father,mother,guardian,other'],
        ]);

        $user = $request->user();

        FamilyMember::where('family_id', $user->family_id)
            ->where('user_id', $user->id)
            ->update(['role_in_family' => $request->role_in_family]);

        return back();
    }

    private function onboardingGoalTemplates(?int $familyId): array
    {
        $templates = GoalTemplate::query()
            ->where(function ($query) use ($familyId) {
                $query->where(function ($shared) {
                    $shared->whereNull('family_id')
                        ->where('is_shared', true);
                });

                if ($familyId) {
                    $query->orWhere('family_id', $familyId);
                }
            })
            ->latest('updated_at')
            ->limit(5)
            ->get([
                'id',
                'title',
                'description',
                'target_lemo',
            ]);

        if ($templates->isNotEmpty()) {
            return $templates
                ->map(fn (GoalTemplate $template) => [
                    'id' => $template->id,
                    'title' => $template->title,
                    'description' => $template->description,
                    'target_lemo' => (int) $template->target_lemo,
                ])
                ->values()
                ->all();
        }

        return [
            ['id' => 1, 'titleKey' => 'onboarding.goalSuggestions.1.title', 'descKey' => 'onboarding.goalSuggestions.1.desc', 'target_lemo' => 8],
            ['id' => 2, 'titleKey' => 'onboarding.goalSuggestions.2.title', 'descKey' => 'onboarding.goalSuggestions.2.desc', 'target_lemo' => 5],
            ['id' => 3, 'titleKey' => 'onboarding.goalSuggestions.3.title', 'descKey' => 'onboarding.goalSuggestions.3.desc', 'target_lemo' => 6],
            ['id' => 4, 'titleKey' => 'onboarding.goalSuggestions.4.title', 'descKey' => 'onboarding.goalSuggestions.4.desc', 'target_lemo' => 5],
            ['id' => 5, 'titleKey' => 'onboarding.goalSuggestions.5.title', 'descKey' => 'onboarding.goalSuggestions.5.desc', 'target_lemo' => 8],
        ];
    }

    private function onboardingAwardTemplates(): array
    {
        return [
            ['id' => 1, 'titleKey' => 'onboarding.awardSuggestions.1.title', 'descKey' => 'onboarding.awardSuggestions.1.desc', 'price_lemo' => 8],
            ['id' => 2, 'titleKey' => 'onboarding.awardSuggestions.2.title', 'descKey' => 'onboarding.awardSuggestions.2.desc', 'price_lemo' => 10],
            ['id' => 3, 'titleKey' => 'onboarding.awardSuggestions.3.title', 'descKey' => 'onboarding.awardSuggestions.3.desc', 'price_lemo' => 12],
            ['id' => 4, 'titleKey' => 'onboarding.awardSuggestions.4.title', 'descKey' => 'onboarding.awardSuggestions.4.desc', 'price_lemo' => 15],
            ['id' => 5, 'titleKey' => 'onboarding.awardSuggestions.5.title', 'descKey' => 'onboarding.awardSuggestions.5.desc', 'price_lemo' => 12],
        ];
    }

    private function latestOnboardingGoal(User $user): ?Goal
    {
        return Goal::query()
            ->where('family_id', $user->family_id)
            ->where('created_by', $user->id)
            ->latest('id')
            ->first();
    }

    private function maxReachableOnboardingStep(User $user): int
    {
        if (! $this->hasOnboardingChild($user)) {
            return 1;
        }

        if (! $this->hasOnboardingGoal($user)) {
            return 2;
        }

        if (! $this->hasOnboardingAward($user)) {
            return 3;
        }

        return self::FIRST_WIN_STEP;
    }

    private function hasOnboardingChild(User $user): bool
    {
        return User::query()
            ->where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->exists();
    }

    private function hasOnboardingGoal(User $user): bool
    {
        return Goal::query()
            ->where('family_id', $user->family_id)
            ->where('created_by', $user->id)
            ->exists();
    }

    private function hasOnboardingAward(User $user): bool
    {
        return Award::query()
            ->where('family_id', $user->family_id)
            ->where('created_by', $user->id)
            ->exists();
    }
}

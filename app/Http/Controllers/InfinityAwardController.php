<?php

namespace App\Http\Controllers;

use App\Models\Award;
use App\Models\Family;
use App\Models\InfinityAward;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InfinityAwardController extends Controller
{
    /**
     * Display infinity awards for the family (Premium only)
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Only for parents
        if ($user->role !== 'parent') {
            abort(403, __('app.infinity_award.parent_only_manage'));
        }

        // Check if family is premium
        $family = Family::find($user->family_id);
        if (! $family || ! $family->hasActivePremium()) {
            abort(403, __('app.infinity_award.premium_only'));
        }

        // Get infinity awards
        $infinityAwards = InfinityAward::where('family_id', $user->family_id)
            ->orderBy('is_active', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($award) {
                return [
                    'id' => $award->id,
                    'title' => $award->title,
                    'description' => $award->description,
                    'price_lemo' => $award->price_lemo,
                    'image' => $award->image,
                    'is_active' => $award->is_active,
                    'last_generated_at' => $award->last_generated_at?->format('Y-m-d'),
                ];
            });

        return Inertia::render('InfinityAwards/Index', [
            'infinityAwards' => $infinityAwards,
        ]);
    }

    /**
     * Store a new infinity award
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Only for parents
        if ($user->role !== 'parent') {
            abort(403, __('app.infinity_award.parent_only_create'));
        }

        // Check if family is premium
        $family = Family::find($user->family_id);
        if (! $family || ! $family->hasActivePremium()) {
            abort(403, __('app.infinity_award.premium_only'));
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price_lemo' => 'required|integer|min:1',
            'image' => 'nullable|string',
        ]);

        $infinityAward = InfinityAward::create([
            'family_id' => $user->family_id,
            'created_by' => $user->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'price_lemo' => $validated['price_lemo'],
            'image' => $validated['image'] ?? null,
            'is_active' => true,
        ]);

        // Create the first award instance
        Award::create([
            'family_id' => $user->family_id,
            'title' => $infinityAward->title,
            'description' => $infinityAward->description,
            'price_lemo' => $infinityAward->price_lemo,
            'image' => $infinityAward->image,
            'created_by' => $user->id,
            'infinity_award_id' => $infinityAward->id,
        ]);

        $infinityAward->last_generated_at = now();
        $infinityAward->save();

        return redirect()->route('infinity-awards.index')
            ->with('success', __('app.infinity_award.created'));
    }

    /**
     * Update an existing infinity award
     */
    public function update(Request $request, InfinityAward $infinityAward)
    {
        $user = $request->user();

        // Check ownership
        if ($infinityAward->family_id !== $user->family_id) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price_lemo' => 'required|integer|min:1',
            'image' => 'nullable|string',
            'is_active' => 'required|boolean',
        ]);

        $infinityAward->update($validated);

        return redirect()->route('infinity-awards.index')
            ->with('success', __('app.infinity_award.updated'));
    }

    /**
     * Delete an infinity award
     */
    public function destroy(InfinityAward $infinityAward, Request $request)
    {
        $user = $request->user();

        // Check ownership
        if ($infinityAward->family_id !== $user->family_id) {
            abort(403);
        }

        $infinityAward->delete();

        return redirect()->route('infinity-awards.index')
            ->with('success', __('app.infinity_award.deleted'));
    }
}

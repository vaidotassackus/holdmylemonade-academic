<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\UserInsightState;
use Illuminate\Http\Request;

class InsightStateController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'insight_id' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:dismissed,acted_on'],
            'reset_dismissed' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('reset_dismissed')) {
            UserInsightState::query()
                ->where('user_id', $request->user()->id)
                ->where('status', 'dismissed')
                ->delete();

            return response()->json([
                'reset' => true,
            ]);
        }

        if (empty($validated['insight_id']) || empty($validated['status'])) {
            return response()->json([
                'message' => 'The insight_id and status fields are required.',
                'errors' => [
                    'insight_id' => empty($validated['insight_id']) ? ['The insight_id field is required.'] : [],
                    'status' => empty($validated['status']) ? ['The status field is required.'] : [],
                ],
            ], 422);
        }

        $now = now();
        $status = $validated['status'];

        $state = UserInsightState::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'insight_id' => $validated['insight_id'],
            ],
            [
                'status' => $status,
                'hidden_until' => $status === 'dismissed'
                    ? $now->copy()->addDay()
                    : $now->copy()->addDays(14),
                'dismissed_at' => $status === 'dismissed' ? $now : null,
                'acted_at' => $status === 'acted_on' ? $now : null,
            ]
        );

        return response()->json([
            'state' => [
                'insight_id' => $state->insight_id,
                'status' => $state->status,
                'hidden_until' => $state->hidden_until?->toIso8601String(),
            ],
        ]);
    }
}

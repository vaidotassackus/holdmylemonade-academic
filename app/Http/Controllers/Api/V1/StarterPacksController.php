<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\StarterPackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Starter packs (a ready set of goals for every kid and rewards for the
 * shop) for the native app. The web lists them on its goals and rewards
 * pages and installs through StarterPackController; both use
 * StarterPackService.
 */
class StarterPacksController extends Controller
{
    public function index(Request $request, StarterPackService $packs): JsonResponse
    {
        return response()->json([
            // Empty until the family has a kid: a pack creates goals per kid.
            'packs' => $packs->catalogFor($request->user()),
        ]);
    }

    public function store(Request $request, string $pack, StarterPackService $packs): JsonResponse
    {
        $result = $packs->installFor($request->user(), $pack);

        return response()->json([
            'title' => $result['title'],
            'created_goals' => (int) $result['created_goals'],
            'created_awards' => (int) $result['created_awards'],
            'message' => $result['success_message'] ?? null,
        ]);
    }
}

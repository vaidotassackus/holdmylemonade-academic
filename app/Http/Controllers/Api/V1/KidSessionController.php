<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Kid mode on a parent's phone for the native app: the token API version of
 * the web's "switch to kid" (SwitchAccountController). The parent gets a
 * Sanctum token for one of their own kids; the app keeps the parent token
 * aside and asks for Face ID before going back to it.
 */
class KidSessionController extends Controller
{
    public function store(Request $request, User $child): JsonResponse
    {
        $parent = $request->user();

        if ($child->role !== 'kid' || (int) $child->family_id !== (int) $parent->family_id) {
            return response()->json(['message' => __('Kid not found or not in your family.')], 403);
        }

        // The name records which parent opened the session.
        $token = $child->createToken('kid-mode:'.$parent->id)->plainTextToken;

        Log::info('[KidSession] Parent switched into a kid on the native app', [
            'parent_id' => $parent->id,
            'kid_id' => $child->id,
        ]);

        return response()->json([
            'token' => $token,
            'user' => MeController::profile($child),
        ]);
    }
}

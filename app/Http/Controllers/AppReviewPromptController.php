<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AppReviewPromptController extends Controller
{
    /**
     * Record that the rating prompt was shown, whether or not the parent rated.
     *
     * Asking a second time is worse than never asking, so this is written as soon
     * as the prompt appears rather than when someone taps through to the store.
     */
    public function markShown(Request $request): Response
    {
        $request->user()
            ->newQuery()
            ->whereKey($request->user()->getKey())
            ->whereNull('app_review_prompt_shown_at')
            ->update(['app_review_prompt_shown_at' => now()]);

        return response()->noContent();
    }
}

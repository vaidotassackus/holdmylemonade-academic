<?php

namespace App\Http\Controllers;

use App\Services\StarterPackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StarterPackController extends Controller
{
    public function store(Request $request, string $pack, StarterPackService $starterPackService): RedirectResponse
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $result = $starterPackService->installFor($request->user(), $pack);

        return back()->with('success', $result['success_message'] ?? null);
    }
}

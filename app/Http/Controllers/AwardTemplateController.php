<?php

namespace App\Http\Controllers;

use App\Models\AwardTemplate;
use Illuminate\Http\Request;

class AwardTemplateController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u, 403);

        $templates = AwardTemplate::query()
            ->where('family_id', $u->family_id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json($templates);
    }

    public function storeWeb(Request $request)
    {
        $u = $request->user();
        abort_unless($u, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_lemo' => ['required', 'integer', 'min:1'],
        ]);

        $tpl = AwardTemplate::create([
            'family_id' => $u->family_id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'price_lemo' => $data['price_lemo'],
        ]);

        return response()->json($tpl, 201);
    }

    public function updateWeb(Request $request, AwardTemplate $template)
    {
        $u = $request->user();
        abort_unless($u && $template->family_id === $u->family_id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_lemo' => ['required', 'integer', 'min:1'],
        ]);

        $template->update($data);

        return response()->json($template);
    }

    public function deleteWeb(Request $request, AwardTemplate $template)
    {
        $u = $request->user();
        abort_unless($u && $template->family_id === $u->family_id, 403);

        $template->delete();

        return response()->json(['status' => 'ok']);
    }
}

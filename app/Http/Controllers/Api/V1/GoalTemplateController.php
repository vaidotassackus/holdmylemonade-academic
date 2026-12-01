<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoalTemplate;
use Illuminate\Http\Request;

class GoalTemplateController extends Controller
{
    /**
     * GET /goal-templates  (ir /goal-templates/list-web jei padarysi aliasą route'uose)
     *
     * Vaikai ir tėvai mato:
     *  - globalius šablonus: family_id = null AND is_shared = true
     *  - savo šeimos šablonus: family_id = user->family_id
     */
    public function listWeb(Request $request)
    {
        $u = $request->user();
        abort_unless($u, 403);

        $templates = GoalTemplate::query()
            ->where(function ($q) {
                $q->whereNull('family_id')
                    ->where('is_shared', true);
            })
            ->orWhere(function ($q) use ($u) {
                $q->where('family_id', $u->family_id);
            })
            ->orderBy('created_at', 'desc')
            ->get([
                'id',
                'title',
                'description',
                'target_lemo',
                'is_shared',
                'created_by',
                'family_id',
                'created_at',
                'updated_at',
            ]);

        return response()->json($templates);
    }

    /**
     * POST /goal-templates  (arba /goal-templates/store-web jei toks route)
     *
     * Šablonus kuria tiek tėvai, tiek vaikai (visi pririšti prie šeimos).
     */
    public function storeWeb(Request $request)
    {
        $u = $request->user();
        abort_unless($u, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'target_lemo' => ['required', 'integer', 'min:1'],
            'is_shared' => ['sometimes', 'boolean'],
        ]);

        $tpl = GoalTemplate::create([
            'family_id' => $u->family_id,
            'created_by' => $u->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'target_lemo' => $data['target_lemo'],
            'is_shared' => $data['is_shared'] ?? true,
        ]);

        return response()->json([
            'message' => 'Goal template created',
            'template' => $tpl,
        ], 201);
    }

    /**
     * PUT /goal-templates/{template}  (arba /goal-templates/{template}/update-web)
     *
     * Atnaujina šabloną (tas pats family_id).
     */
    public function updateWeb(Request $request, GoalTemplate $template)
    {
        $u = $request->user();
        abort_unless($u, 403);

        // redaguoti gali tik tos pačios šeimos narys
        abort_unless($template->family_id === $u->family_id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'target_lemo' => ['required', 'integer', 'min:1'],
            'is_shared' => ['sometimes', 'boolean'],
        ]);

        $template->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'target_lemo' => $data['target_lemo'],
            'is_shared' => $data['is_shared'] ?? true,
        ]);

        return response()->json([
            'message' => 'Goal template updated',
            'template' => $template->fresh(),
        ]);
    }

    /**
     * DELETE /goal-templates/{template}  (arba /goal-templates/{template}/delete-web)
     *
     * Šeimos šabloną gali trinti tik tos šeimos tėvas; globalūs šablonai nekintami.
     */
    public function destroyWeb(Request $request, GoalTemplate $template)
    {
        $u = $request->user();
        abort_unless($u, 403);

        abort_if($template->family_id === null, 403, 'Global templates cannot be deleted.');
        abort_unless(
            $u->role === 'parent' && (int) $template->family_id === (int) $u->family_id,
            403
        );

        $template->delete();

        return response()->json([
            'message' => 'Goal template deleted',
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Inertia\Inertia;

class SwitchAccountController extends Controller
{
    /**
     * Switch to a kid's account (parent only)
     */
    public function switchToKid(Request $request, $kidId)
    {
        $parent = $request->user();

        // Only parents can switch
        if (! $parent || $parent->role !== 'parent') {
            session()->flash('error', __('Only parents can switch accounts.'));

            return redirect()->route('dashboard');
        }

        // Find the kid
        $kid = User::where('id', $kidId)
            ->where('role', 'kid')
            ->where('family_id', $parent->family_id)
            ->first();

        if (! $kid) {
            session()->flash('error', __('Kid not found or not in your family.'));

            return redirect()->route('dashboard');
        }

        // Store parent ID and demo mode before logout
        $parentId = $parent->id;
        $isDemo = session('demo_mode', false);

        \Log::info('[SwitchAccount] Switching from parent to kid', [
            'parent_id' => $parentId,
            'kid_id' => $kid->id,
            'demo_mode' => $isDemo,
        ]);

        // Logout parent (destroys session)
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Login as kid (creates new session)
        Auth::login($kid, true);
        $request->session()->regenerate();

        // Store original parent ID in the NEW session
        Session::put('original_parent_id', $parentId);

        // Preserve demo mode flag
        if ($isDemo) {
            Session::put('demo_mode', true);
        }

        \Log::info('[SwitchAccount] Switched successfully', [
            'new_user_id' => Auth::id(),
            'new_user_role' => Auth::user()->role,
        ]);

        // Redirect to dashboard (Inertia will intercept as SPA navigation)
        return redirect()->route('dashboard');
    }

    /**
     * Switch back to parent account
     */
    public function switchBackToParent(Request $request)
    {
        // Get the original parent ID and demo mode from session BEFORE logout
        $originalParentId = Session::get('original_parent_id');
        $isDemo = session('demo_mode', false);

        if (! $originalParentId) {
            session()->flash('error', __('No parent account to switch back to.'));

            return redirect()->route('dashboard');
        }

        // Find the original parent
        $parent = User::find($originalParentId);

        if (! $parent || $parent->role !== 'parent') {
            session()->flash('error', __('Original parent account not found.'));

            return redirect()->route('dashboard');
        }

        // Logout kid (destroys session)
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Login as parent (creates new session)
        Auth::login($parent, true);
        $request->session()->regenerate();

        // Clear impersonation marker (optional but nice)
        Session::forget('original_parent_id');

        // Preserve demo mode flag
        if ($isDemo) {
            Session::put('demo_mode', true);
        }

        \Log::info('[SwitchAccount] Switched back to parent', [
            'new_user_id' => Auth::id(),
            'new_user_role' => Auth::user()->role,
        ]);

        // Redirect to dashboard (Inertia will intercept as SPA navigation)
        return redirect()->route('dashboard');
    }
}

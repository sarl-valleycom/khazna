<?php

namespace App\Http\Controllers\Settings;

use App\Auth\LoginCode;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Each user makes or removes their own 4-digit login code. The app picks the
 * code (every code must be different) and shows it once; nobody else sees it.
 */
class LoginCodeController extends Controller
{
    public function store(Request $request, LoginCode $codes): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $code = $codes->generate($user);

        return back()->with('newLoginCode', $code);
    }

    public function destroy(Request $request, LoginCode $codes): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $codes->remove($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Login code removed.')]);

        return back();
    }
}

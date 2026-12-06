<?php

namespace App\Http\Controllers\Attendance;

use App\Attendance\CodeEntryLimits;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Too many wrong codes paused code entry for everyone: the owner lets
 * employees check in again. Limits per address stay, so a guesser is still
 * held back.
 */
class ResumeCodeEntryController extends Controller
{
    public function __invoke(Request $request, CodeEntryLimits $limits): RedirectResponse
    {
        $this->authorize('manage-attendance');

        $limits->resume();

        Log::info('Attendance page: code entry resumed by the owner.', ['user_id' => $request->user()?->id]);

        return back(303)->with('success', __('Employees can enter their code again.'));
    }
}

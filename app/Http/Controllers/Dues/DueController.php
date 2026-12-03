<?php

namespace App\Http\Controllers\Dues;

use App\Actions\Dues\AdjustDueAmount;
use App\Actions\Dues\CancelDue;
use App\Actions\Dues\CreateManualDue;
use App\Actions\Dues\PostponeDue;
use App\Actions\Payments\SettleDueBeforeKhazna;
use App\Data\DueInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dues\CancelDueRequest;
use App\Http\Requests\Dues\DueRequest;
use App\Http\Requests\Dues\PostponeDueRequest;
use App\Http\Requests\Dues\SettleBeforeKhaznaRequest;
use App\Models\Client;
use App\Models\Due;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DueController extends Controller
{
    public function store(DueRequest $request, Client $client, CreateManualDue $create): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorize('create', Due::class);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $create->handle($actor, $client, DueInput::fromRequest($request));

        return back(303)->with('success', __('Due created.'));
    }

    public function postpone(PostponeDueRequest $request, Due $due, PostponeDue $postpone): RedirectResponse
    {
        $this->authorize('postpone', $due);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $validated = $request->validated();
        $postpone->handle($due, $validated['new_due_on'], $validated['reason'], $actor);

        return back(303)->with('success', __('Due postponed.'));
    }

    /** Records that this due was paid before Khazna existed (owner and finance only). */
    public function settleBeforeKhazna(SettleBeforeKhaznaRequest $request, Due $due, SettleDueBeforeKhazna $settle): RedirectResponse
    {
        $this->authorize('settleBeforeKhazna', $due);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $validated = $request->validated();
        $settle->handle($actor, $due, (int) $validated['amount_cents'], (string) $validated['paid_on'], $validated['notes'] ?? null);

        return back(303)->with('success', __('Recorded as paid before Khazna.'));
    }

    public function cancel(CancelDueRequest $request, Due $due, CancelDue $cancel): RedirectResponse
    {
        $this->authorize('cancel', $due);

        $cancel->handle($due, (string) $request->validated('reason'));

        return back(303)->with('success', __('Due canceled.'));
    }

    /** Change what an open due asks for, with a reason (BIL-04). */
    public function adjust(Request $request, Due $due, AdjustDueAmount $adjust): RedirectResponse
    {
        $this->authorize('adjust', $due);

        $validated = $request->validate([
            'amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999999'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $adjust->handle($due, (int) $validated['amount_cents'], $validated['reason']);

        return back(303)->with('success', __('Due adjusted.'));
    }
}

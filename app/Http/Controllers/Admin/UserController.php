<?php

namespace App\Http\Controllers\Admin;

use App\Data\OfficeOptionData;
use App\Data\PaymentAccountData;
use App\Data\UserRowData;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserStoreRequest;
use App\Http\Requests\Admin\UserUpdateRequest;
use App\Models\Account;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        // The table pages and sorts on the server, like every other list: 10, 25 or 50 rows
        // (10 when none is given, as the table assumes), by name either way.
        $perPage = in_array($request->integer('per_page', 10), [10, 25, 50], true) ? $request->integer('per_page', 10) : 10;
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $users = User::query()
            ->with(['office', 'ownAccount:id,name'])
            ->orderBy('name', $direction)
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        $offices = Office::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Office $office): OfficeOptionData => new OfficeOptionData($office->id, $office->name, $office->city))
            ->all();

        return Inertia::render('admin/Users', [
            'users' => $users->getCollection()
                ->map(fn (User $user): UserRowData => UserRowData::fromUser($user, $request->user()))
                ->values()
                ->all(),
            'total' => $users->total(),
            'page' => $users->currentPage(),
            'perPage' => $users->perPage(),
            'sort' => 'name',
            'direction' => $direction,
            'offices' => $offices,
            // Closed accounts only when someone is still held to one, so the form can say so.
            'accounts' => Account::query()->withoutHistory()
                ->where(fn ($account) => $account->where('active', true)
                    ->orWhereIn('id', User::query()->whereNotNull('own_account_id')->select('own_account_id')))
                ->with('office:id,name')
                ->orderBy('office_id')
                ->orderBy('name')
                ->get()
                ->map(function (Account $account): PaymentAccountData {
                    $option = PaymentAccountData::fromAccount($account);
                    $option->name = $account->active ? $option->name : __(':account (inactive)', ['account' => $option->name]);

                    return $option;
                })
                ->all(),
            'roles' => collect(Role::cases())->map(fn (Role $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
            ])->all(),
        ]);
    }

    public function store(UserStoreRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validated();

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'office_id' => $validated['office_id'] ?? null,
            'own_account_id' => $validated['role'] === Role::Owner->value ? null : ($validated['own_account_id'] ?? null),
            'active' => $validated['active'] ?? true,
            'vault_access' => $validated['vault_access'] ?? false,
            'password' => $validated['password'],
        ]);

        $user->markEmailAsVerified();

        return to_route('users.index', [], 303)->with('success', __('User created.'));
    }

    public function update(UserUpdateRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validated();
        $actor = $request->user();

        if ($actor !== null && $actor->is($user) && ! $validated['active']) {
            throw ValidationException::withMessages([
                'active' => __('You cannot deactivate your own account.'),
            ]);
        }

        $nextRole = Role::from($validated['role']);

        if ($user->role === Role::Owner
            && $user->active
            && ($nextRole !== Role::Owner || ! $validated['active'])
            && ! User::query()
                ->whereKeyNot($user->id)
                ->where('role', Role::Owner)
                ->where('active', true)
                ->exists()) {
            throw ValidationException::withMessages([
                'role' => __('At least one active owner is required.'),
            ]);
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $nextRole,
            'office_id' => $validated['office_id'] ?? null,
            // An owner sees every account, so becoming one lifts the restriction.
            'own_account_id' => $nextRole === Role::Owner ? null : ($validated['own_account_id'] ?? null),
            'active' => $validated['active'],
            'vault_access' => $validated['vault_access'] ?? $user->vault_access,
        ]);

        return to_route('users.index', [], 303)->with('success', __('User updated.'));
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        return $status === Password::RESET_LINK_SENT
            ? to_route('users.index', [], 303)->with('success', __('Password reset link sent.'))
            : to_route('users.index', [], 303)->with('error', __($status));
    }

    public function setPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('setPassword', $user);

        $validated = $request->validate([
            'password' => ['required', 'string', PasswordRule::defaults(), 'confirmed'],
        ]);

        $user->forceFill([
            'password' => $validated['password'],
            // A "remember me" cookie from before must not sign them back in with the old password.
            'remember_token' => Str::random(60),
        ])->save();

        // Whoever was signed in with the old password is signed out everywhere (sessions live in
        // the database). An owner setting their own password keeps the session they are using.
        DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($this->actor($request)->is($user), fn ($query) => $query->where('id', '!=', $request->session()->getId()))
            ->delete();

        return to_route('users.index', [], 303)->with('success', __('Password updated.'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        abort_if($this->actor($request)->is($user), 403, __('You cannot delete your own account.'));

        if ($user->role === Role::Owner
            && $user->active
            && ! User::query()
                ->whereKeyNot($user->id)
                ->where('role', Role::Owner)
                ->where('active', true)
                ->exists()) {
            return to_route('users.index', [], 303)->with('error', __('At least one active owner is required.'));
        }

        try {
            $user->delete();
            // The database refuses to delete a user that postponements or other records still point to.
            // @phpstan-ignore catch.neverThrown
        } catch (QueryException) {
            return to_route('users.index', [], 303)->with(
                'error',
                __('This user is linked to other records and cannot be deleted. Deactivate the account instead.'),
            );
        }

        return to_route('users.index', [], 303)->with('success', __('User deleted.'));
    }
}

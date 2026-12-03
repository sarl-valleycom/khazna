<?php

namespace App\Support\Notifications;

use App\Enums\Capability;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\User;
use App\Notifications\KhaznaNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sends Khazna's notifications (NTF-01, NTF-02): to active people who may see the type and
 * did not turn it off, once per person and key. A message with amounts goes only to people
 * who see billing; everyone else gets the version without them (NTF-05).
 */
class Notifier
{
    /**
     * @param  iterable<User|int|null>  $recipients
     * @param  string|null  $billingBody  The detail with amounts, for people with billing.view.
     * @return int How many people were notified.
     */
    public function send(
        iterable $recipients,
        NotificationType $type,
        string $key,
        string $url,
        string $title,
        ?string $body = null,
        ?string $billingBody = null,
        ?string $action = null,
    ): int {
        $sent = 0;

        foreach ($this->users($recipients) as $user) {
            if (! $user->active || ! NotificationPreferences::wants($user, $type)) {
                continue;
            }

            $exists = DB::table('notifications')
                ->where('notifiable_type', $user->getMorphClass())
                ->where('notifiable_id', $user->id)
                ->where('dedupe_key', $key)
                ->exists();

            if ($exists) {
                continue;
            }

            $detail = $billingBody !== null && $user->hasCapability(Capability::BillingView) ? $billingBody : $body;

            try {
                $user->notify(new KhaznaNotification($type, $title, $detail, $url, $key, $action));
                $sent++;
            } catch (UniqueConstraintViolationException) {
                // Sent by a concurrent run.
            }
        }

        return $sent;
    }

    /** @return Collection<int, User> */
    public function owners(): Collection
    {
        return User::query()->where('active', true)->where('role', Role::Owner->value)->orderBy('id')->get();
    }

    /** @return Collection<int, User> */
    public function withCapability(Capability $capability): Collection
    {
        $roles = array_values(array_filter(Role::cases(), fn (Role $role): bool => $role->has($capability)));

        return User::query()
            ->where('active', true)
            ->where(fn ($query) => $query
                ->whereIn('role', array_map(fn (Role $role): string => $role->value, $roles))
                // Vault access is given per person, not by role (08.3).
                ->when($capability === Capability::VaultUse, fn ($query) => $query->orWhere('vault_access', true)))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  iterable<User|int|null>  $recipients
     * @return Collection<int, User>
     */
    private function users(iterable $recipients): Collection
    {
        $users = collect();
        $ids = [];

        foreach ($recipients as $recipient) {
            if ($recipient instanceof User) {
                $users->put($recipient->id, $recipient);
            } elseif (is_int($recipient)) {
                $ids[] = $recipient;
            }
        }

        $missing = array_values(array_diff(array_unique($ids), $users->keys()->all()));

        if ($missing !== []) {
            foreach (User::query()->whereKey($missing)->get() as $user) {
                $users->put($user->id, $user);
            }
        }

        return $users->values();
    }
}

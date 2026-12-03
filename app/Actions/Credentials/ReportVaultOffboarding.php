<?php

namespace App\Actions\Credentials;

use App\Enums\Capability;
use App\Enums\NotificationType;
use App\Mail\VaultOffboardingReport;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Notifications\Notifier;
use App\Support\Vault\OffboardingReport;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Someone lost vault access, by deactivation or by losing the flag (VLT-14): the people with
 * vault.audit get the list of every secret they saw or set in the last 12 months, in the bell
 * and by email, as a rotation checklist. Nothing to report when there is none.
 */
class ReportVaultOffboarding
{
    public function __construct(private readonly Notifier $notifier) {}

    /** @return int How many credentials the report lists. */
    public function handle(User $user): int
    {
        $rows = OffboardingReport::for($user);

        if ($rows === []) {
            return 0;
        }

        $auditors = $this->notifier->withCapability(Capability::VaultAudit)
            ->reject(fn (User $auditor): bool => $auditor->id === $user->id);
        $url = '/vault/offboarding/'.$user->id;
        $title = trans_choice(
            '{1} :name lost vault access: one secret to change|[2,*] :name lost vault access: :count secrets to change',
            count($rows),
            ['name' => $user->name],
        );
        $labels = array_map(fn (array $row): string => $row['label'].($row['client'] !== null ? ' ('.$row['client'].')' : ''), $rows);
        $body = implode(', ', array_slice($labels, 0, 5)).(count($labels) > 5 ? ', …' : '');

        $this->notifier->send(
            $auditors,
            NotificationType::VaultOffboarding,
            'vault-offboarding:'.$user->id.':'.AlgerianDate::now()->utc()->format('YmdHis'),
            $url,
            $title,
            $body,
        );

        // The bell already holds the checklist. A mail server that is down must not undo the
        // change to the user, nor keep the report from the other auditors.
        foreach ($auditors as $auditor) {
            try {
                Mail::to($auditor)->send(new VaultOffboardingReport($auditor, $user, $rows, url($url)));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return count($rows);
    }
}

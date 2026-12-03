<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Deadlines\MoveTargetApiDeadlines;
use App\Data\SettingsPageData;
use App\Enums\Cycle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsUpdateRequest;
use App\Models\Setting;
use App\Queries\SuspensionQuery;
use App\Support\AuditContext;
use App\Support\Deadlines\DefaultDeadlines;
use App\Support\Renewals\RenewalLadder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(): Response
    {
        $this->authorize('viewAny', Setting::class);

        [$targetApiMonth, $targetApiDay] = DefaultDeadlines::targetApiMonthDay();

        return Inertia::render('admin/Settings', [
            'page' => new SettingsPageData(
                weekStart: (string) Setting::current(Setting::WEEK_START, (string) config('khazna.week_starts_on')),
                reminderTemplate: (string) Setting::current(Setting::REMINDER_TEMPLATE, (string) config('khazna.reminder_template')),
                currencyLabel: (string) Setting::current(Setting::CURRENCY_LABEL, (string) config('khazna.currency_symbol')),
                salaryDueDay: (int) Setting::current(Setting::SALARY_DUE_DAY, (string) config('khazna.salary_due_day')),
                milestonePaymentTermDays: (int) Setting::current(Setting::MILESTONE_PAYMENT_TERM_DAYS, '0'),
                weekStartOptions: [
                    'saturday' => 'Saturday',
                    'sunday' => 'Sunday',
                    'monday' => 'Monday',
                ],
                renewalLadder: array_map(fn (array $steps): string => implode(', ', $steps), RenewalLadder::all()),
                renewalCycles: collect(array_keys(RenewalLadder::DEFAULT_STEPS))
                    ->mapWithKeys(fn (string $cycle): array => [$cycle => Cycle::from($cycle)->label()])
                    ->all(),
                renewalTemplates: RenewalLadder::templates(),
                storeTargetApiMonth: $targetApiMonth,
                storeTargetApiDay: $targetApiDay,
                suspensionAfterDays: SuspensionQuery::thresholdDays(),
                monitorQuietDays: (int) Setting::current(Setting::MONITOR_QUIET_DAYS, '7'),
            ),
        ]);
    }

    public function update(SettingsUpdateRequest $request, AuditContext $audit, MoveTargetApiDeadlines $moveTargetApi): RedirectResponse
    {
        $this->authorize('update', Setting::class);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $audit, $moveTargetApi): void {
            $audit->withReason('Settings updated by the owner', function () use ($validated, $moveTargetApi): void {
                Setting::put(Setting::WEEK_START, $validated['week_start']);
                Setting::put(Setting::REMINDER_TEMPLATE, $validated['reminder_template']);
                Setting::put(Setting::CURRENCY_LABEL, $validated['currency_label']);
                Setting::put(Setting::SALARY_DUE_DAY, (string) $validated['salary_due_day']);

                if (isset($validated['milestone_payment_term_days'])) {
                    Setting::put(Setting::MILESTONE_PAYMENT_TERM_DAYS, (string) $validated['milestone_payment_term_days']);
                }

                if (isset($validated['renewal_ladder'])) {
                    $ladder = RenewalLadder::all();

                    foreach ($validated['renewal_ladder'] as $cycle => $text) {
                        $ladder[$cycle] = RenewalLadder::clean(explode(',', (string) $text));
                    }

                    Setting::put(Setting::RENEWAL_LADDER, (string) json_encode($ladder));
                }

                if (isset($validated['renewal_templates'])) {
                    $templates = RenewalLadder::templates();

                    foreach ($validated['renewal_templates'] as $phase => $languages) {
                        foreach ($languages as $language => $text) {
                            $templates[$phase][$language] = trim((string) $text);
                        }
                    }

                    Setting::put(Setting::RENEWAL_TEMPLATES, (string) json_encode($templates, JSON_UNESCAPED_UNICODE));
                }

                if (isset($validated['store_target_api_month'], $validated['store_target_api_day'])) {
                    $date = sprintf('%02d-%02d', $validated['store_target_api_month'], $validated['store_target_api_day']);

                    if ($date !== Setting::current(Setting::STORE_TARGET_API_DATE, '08-31')) {
                        Setting::put(Setting::STORE_TARGET_API_DATE, $date);
                        // DL-03: the open deadlines follow the new date.
                        $moveTargetApi->handle();
                    }
                }

                if (isset($validated['suspension_after_days'])) {
                    Setting::put(Setting::SUSPENSION_AFTER_DAYS, (string) $validated['suspension_after_days']);
                }

                if (isset($validated['monitor_quiet_days'])) {
                    Setting::put(Setting::MONITOR_QUIET_DAYS, (string) $validated['monitor_quiet_days']);
                }
            });
        });

        return to_route('settings.edit', [], 303)->with('success', __('Settings saved.'));
    }
}

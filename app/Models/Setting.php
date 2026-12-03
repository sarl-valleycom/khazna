<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\SettingsStore;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string|null $value
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use Auditable;

    public const WEEK_START = 'week_start';

    public const REMINDER_TEMPLATE = 'reminder_template';

    public const CURRENCY_LABEL = 'currency_label';

    public const SALARY_DUE_DAY = 'salary_due_day';

    public const MILESTONE_PAYMENT_TERM_DAYS = 'milestone_payment_term_days';

    /** The last ledger:verify result (JSON), shown to the owner on the dashboard. */
    public const LEDGER_CHECK = 'ledger_check';

    /** Renewal notice ladder per cycle (JSON: cycle => list of day offsets), see RenewalLadder. */
    public const RENEWAL_LADDER = 'renewal_ladder';

    /** Renewal message templates (JSON: phase => language => text), see RenewalLadder. */
    public const RENEWAL_TEMPLATES = 'renewal_templates';

    /** Google Play's yearly target-API deadline, as MM-DD (DL-03). */
    public const STORE_TARGET_API_DATE = 'store_target_api_date';

    /** Days a due must be overdue before its services are proposed for suspension (SUS-01). */
    public const SUSPENSION_AFTER_DAYS = 'suspension_after_days';

    /** Days a new monitor stays quiet before it notifies anyone (MON-07). */
    public const MONITOR_QUIET_DAYS = 'monitor_quiet_days';

    public static function current(string $key, ?string $default = null): ?string
    {
        return app(SettingsStore::class)->get($key, $default);
    }

    public static function put(string $key, ?string $value): self
    {
        $setting = static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );

        app(SettingsStore::class)->remember($key, $value);

        return $setting;
    }
}

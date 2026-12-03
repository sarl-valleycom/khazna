<?php

namespace App\Actions\Payments;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Office;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The "History (before Khazna)" account a user records old payments into: the one of their
 * own office, or of the first active office for a user who is not restricted. Created the
 * first time it is needed, one per office, because a restricted user may only use their
 * own office's accounts.
 */
class ResolveHistoryAccount
{
    public const string NAME = 'History (before Khazna)';

    /** Any date before Khazna existed; old payments can be dated as far back as needed. */
    public const string OPENING_DATE = '2000-01-01';

    public function handle(User $actor): Account
    {
        $officeId = $actor->office_id ?? Office::query()->where('active', true)->orderBy('id')->value('id');

        if ($officeId === null) {
            throw ValidationException::withMessages([
                'account_id' => __('Create an office first: the History account belongs to one.'),
            ]);
        }

        $account = Account::query()->createOrFirst(
            ['office_id' => $officeId, 'name' => self::NAME],
            [
                'type' => AccountType::Historical,
                'opening_balance_cents' => 0,
                'opening_date' => self::OPENING_DATE,
                'active' => true,
            ],
        );

        if (! $account->isHistorical()) {
            throw new LogicException(sprintf('An account named "%s" exists in office %d but is not a History account.', self::NAME, $officeId));
        }

        return $account;
    }
}

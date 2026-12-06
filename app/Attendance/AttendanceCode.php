<?php

namespace App\Attendance;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Support\AlgerianDate;
use App\Support\ShortCode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * The personal code an employee types on the attendance page. Lookups use a
 * keyed hash (HMAC with the app key), which also keeps a code unique. The code
 * itself is kept encrypted with the app key so the owner can read it again; a
 * database copy alone does not reveal it.
 *
 * Codes are 4 digits so they are quick to type at every check-in. That makes
 * them guessable, so the attendance page limits wrong codes as tightly as the
 * login code does (see WorkController::codeLimits).
 */
final class AttendanceCode
{
    public const LENGTH = 4;

    /** Codes used to be 6 digits. Those still work until the owner makes a new one. */
    public const OLD_LENGTH = 6;

    /** Makes a new code, replacing any old one, and returns it. */
    public function generate(Employee $employee): string
    {
        for ($try = 0; $try < 50; $try++) {
            $code = ShortCode::random(self::LENGTH);
            $hash = $this->hash($code);

            // Codes of former employees stay taken, so they never open someone else's day.
            if (Employee::withTrashed()->where('attendance_code_hash', $hash)->exists()) {
                continue;
            }

            try {
                $employee->forceFill([
                    'attendance_code_hash' => $hash,
                    'attendance_code_encrypted' => Crypt::encryptString($code),
                    'attendance_code_set_at' => AlgerianDate::now()->utc(),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                // Someone else got the same code at the same moment: pick again.
                continue;
            }

            return $code;
        }

        throw new RuntimeException('Could not find a free attendance code.');
    }

    public function revoke(Employee $employee): void
    {
        $employee->forceFill([
            'attendance_code_hash' => null,
            'attendance_code_encrypted' => null,
            'attendance_code_set_at' => null,
        ])->save();
    }

    /** The current code, or null when none is set or it was made before codes could be read back. */
    public function reveal(Employee $employee): ?string
    {
        if ($employee->attendance_code_encrypted === null) {
            return null;
        }

        try {
            return Crypt::decryptString($employee->attendance_code_encrypted);
        } catch (DecryptException) {
            return null;
        }
    }

    /** The active employee who owns this code, if any. */
    public function find(string $input): ?Employee
    {
        $code = preg_replace('/\D/', '', $input) ?? '';

        if (! in_array(strlen($code), [self::LENGTH, self::OLD_LENGTH], true)) {
            return null;
        }

        return Employee::query()
            ->where('attendance_code_hash', $this->hash($code))
            ->where('status', EmployeeStatus::Active)
            ->first();
    }

    /**
     * A fingerprint of the employee's current code. The page keeps it in the
     * session, so replacing or removing the code ends every sign-in made with
     * the old one.
     */
    public function fingerprint(Employee $employee): ?string
    {
        return $employee->attendance_code_hash === null
            ? null
            : hash('sha256', $employee->attendance_code_hash);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Support\Phone;
use InvalidArgumentException;

class ParseClientCsv
{
    /**
     * @return array{
     *     rows: list<array{line: int, status: string, name: string|null, phone_display: string|null, reason: string|null}>,
     *     valid_rows: list<array{name: string, contact: string|null, phone: string|null, email: string|null, address: string|null, notes: string|null}>,
     *     total_count: int,
     *     valid_count: int,
     *     invalid_count: int,
     *     duplicate_count: int
     * }
     */
    public function handle(string $contents): array
    {
        $contents = $this->utf8($contents);
        $delimiter = $this->delimiter($contents);

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new InvalidArgumentException(__('The file could not be read.'));
        }

        fwrite($stream, $contents);
        rewind($stream);

        $header = fgetcsv($stream, 0, $delimiter, '"', '\\');

        if ($header === false) {
            fclose($stream);

            throw new InvalidArgumentException(__('The file has no header row.'));
        }

        $columns = $this->columns($header);
        // Only the name, as in the client form: a missing phone is listed on the Data quality page.
        $missing = array_diff(['name'], array_keys($columns));

        if ($missing !== []) {
            fclose($stream);

            throw new InvalidArgumentException(__('The CSV is missing the required column: :columns.', [
                'columns' => implode(', ', $missing),
            ]));
        }

        $rows = [];
        $validData = [];
        $seenPhones = [];
        $seenNames = [];
        $line = 1;

        while (($record = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            $line++;

            if ($record === [null] || $this->isEmpty($record)) {
                continue;
            }

            $record = array_pad($record, count($header), '');
            $name = $this->field($record, $columns, 'name');
            $contact = $this->field($record, $columns, 'contact');
            $phone = $this->field($record, $columns, 'phone');
            $email = $this->field($record, $columns, 'email');
            $address = $this->field($record, $columns, 'address');
            $notes = $this->field($record, $columns, 'notes');
            $errors = [];

            if ($name === '') {
                $errors[] = __('Name is required.');
            } elseif (mb_strlen($name) > 255) {
                $errors[] = __('Name must be 255 characters or less.');
            }

            if ($contact !== '' && mb_strlen($contact) > 255) {
                $errors[] = __('Contact must be 255 characters or less.');
            }

            $normalizedPhone = Phone::normalize($phone);

            if ($phone !== '' && $normalizedPhone === null) {
                $errors[] = __('Enter a valid Algerian phone number, for example 0550 12 34 56 or 021 23 45 67.');
            }

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = __('Enter a valid email address.');
            }

            if (mb_strlen($address) > 1000) {
                $errors[] = __('Address must be 1000 characters or less.');
            }

            if (mb_strlen($notes) > 5000) {
                $errors[] = __('Notes must be 5000 characters or less.');
            }

            $status = $errors === [] ? 'valid' : 'invalid';
            $reason = $errors === [] ? null : implode(' ', $errors);

            if ($status === 'valid') {
                if ($normalizedPhone !== null && isset($seenPhones[$normalizedPhone])) {
                    $status = 'duplicate';
                    $reason = (string) __('Same phone as line :line.', ['line' => $seenPhones[$normalizedPhone]]);
                } elseif ($normalizedPhone === null && isset($seenNames[self::nameKey($name)])) {
                    // Without a phone, the name is all there is to tell two rows apart.
                    $status = 'duplicate';
                    $reason = (string) __('Same name as line :line.', ['line' => $seenNames[self::nameKey($name)]]);
                } else {
                    if ($normalizedPhone !== null) {
                        $seenPhones[$normalizedPhone] = $line;
                    }

                    $seenNames[self::nameKey($name)] ??= $line;

                    $validData[$line] = [
                        'name' => $name,
                        'contact' => $contact === '' ? null : $contact,
                        'phone' => $normalizedPhone,
                        'email' => $email === '' ? null : $email,
                        'address' => $address === '' ? null : $address,
                        'notes' => $notes === '' ? null : $notes,
                    ];
                }
            }

            $rows[] = [
                'line' => $line,
                'status' => $status,
                'name' => $name === '' ? null : $name,
                'phone_display' => Phone::formatLocal($phone),
                'reason' => $reason,
            ];
        }

        fclose($stream);

        if ($rows === []) {
            throw new InvalidArgumentException(__('The file has no data rows.'));
        }

        $this->flagExistingPhones($rows, $validData, $seenPhones);
        $this->flagExistingNames($rows, $validData);

        $validRows = [];

        foreach ($rows as $row) {
            if ($row['status'] !== 'valid') {
                continue;
            }

            $data = $validData[$row['line']] ?? null;

            if ($data !== null) {
                $validRows[] = $data;
            }
        }

        $counts = ['valid' => 0, 'invalid' => 0, 'duplicate' => 0];

        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }

        return [
            'rows' => $rows,
            'valid_rows' => $validRows,
            'total_count' => count($rows),
            'valid_count' => $counts['valid'],
            'invalid_count' => $counts['invalid'],
            'duplicate_count' => $counts['duplicate'],
        ];
    }

    private function utf8(string $contents): string
    {
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        if (str_starts_with($contents, "\xFF\xFE") || str_starts_with($contents, "\xFE\xFF")) {
            throw new InvalidArgumentException(__('The file must be UTF-8. In Excel, choose Save As → CSV UTF-8 (Comma delimited).'));
        }

        if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidArgumentException(__('The file must be UTF-8. In Excel, choose Save As → CSV UTF-8 (Comma delimited).'));
        }

        if (trim($contents) === '') {
            throw new InvalidArgumentException(__('The file is empty.'));
        }

        return $contents;
    }

    private function delimiter(string $contents): string
    {
        $firstLine = preg_split('/\r\n|\n|\r/', $contents)[0] ?? '';
        $delimiters = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($delimiters);

        $delimiter = array_key_first($delimiters);

        if ($delimiters[$delimiter] === 0) {
            throw new InvalidArgumentException(__('This does not look like a CSV file with commas between the columns. Download the template to see the layout.'));
        }

        return $delimiter;
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    private function columns(array $header): array
    {
        $aliases = [
            'client' => 'name',
            'client_name' => 'name',
            'phone_number' => 'phone',
            'mobile' => 'phone',
            'contact_person' => 'contact',
        ];

        $columns = [];

        foreach ($header as $index => $value) {
            $key = strtolower(trim((string) $value));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
            $key = trim($key, '_');

            if ($key === '') {
                continue;
            }

            $columns[$aliases[$key] ?? $key] = $index;
        }

        return $columns;
    }

    /**
     * @param  array<int, string|null>  $record
     * @param  array<string, int>  $columns
     */
    private function field(array $record, array $columns, string $key): string
    {
        $index = $columns[$key] ?? null;

        if ($index === null) {
            return '';
        }

        return trim((string) ($record[$index] ?? ''));
    }

    /**
     * @param  array<int, string|null>  $record
     */
    private function isEmpty(array $record): bool
    {
        foreach ($record as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{line: int, status: string, name: string|null, phone_display: string|null, reason: string|null}>  $rows
     * @param  array<int, array{name: string, contact: string|null, phone: string|null, email: string|null, address: string|null, notes: string|null}>  $validData
     * @param  array<string, int>  $seenPhones
     */
    private function flagExistingPhones(array &$rows, array &$validData, array $seenPhones): void
    {
        if ($seenPhones === []) {
            return;
        }

        $existing = [];

        foreach (array_chunk(array_keys($seenPhones), 500) as $phones) {
            $clients = Client::withTrashed()
                ->whereIn('phone', $phones)
                ->get(['name', 'phone']);

            foreach ($clients as $client) {
                $existing[$client->phone] ??= $client->name;
            }
        }

        foreach ($rows as $index => $row) {
            if ($row['status'] !== 'valid') {
                continue;
            }

            $line = $row['line'];
            $data = $validData[$line] ?? null;

            if ($data === null || $data['phone'] === null || ! isset($existing[$data['phone']])) {
                continue;
            }

            $rows[$index]['status'] = 'duplicate';
            $rows[$index]['reason'] = (string) __('A client with this phone already exists: :name.', ['name' => $existing[$data['phone']]]);
            unset($validData[$line]);
        }
    }

    /**
     * A row without a phone whose name is already a client's: importing the same file twice
     * must not add those clients again.
     *
     * @param  list<array{line: int, status: string, name: string|null, phone_display: string|null, reason: string|null}>  $rows
     * @param  array<int, array{name: string, contact: string|null, phone: string|null, email: string|null, address: string|null, notes: string|null}>  $validData
     */
    private function flagExistingNames(array &$rows, array &$validData): void
    {
        $names = array_values(array_map(fn (array $data): string => $data['name'], array_filter($validData, fn (array $data): bool => $data['phone'] === null)));

        if ($names === []) {
            return;
        }

        $existing = [];

        foreach (array_chunk($names, 500) as $chunk) {
            foreach (Client::withTrashed()->whereIn('name', $chunk)->pluck('name') as $name) {
                $existing[self::nameKey($name)] ??= $name;
            }
        }

        foreach ($rows as $index => $row) {
            $data = $validData[$row['line']] ?? null;

            if ($row['status'] !== 'valid' || $data === null || $data['phone'] !== null || ! isset($existing[self::nameKey($data['name'])])) {
                continue;
            }

            $rows[$index]['status'] = 'duplicate';
            $rows[$index]['reason'] = (string) __('A client with this name already exists: :name.', ['name' => $existing[self::nameKey($data['name'])]]);
            unset($validData[$row['line']]);
        }
    }

    /** A name as compared for duplicates: case and repeated spaces aside. */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}

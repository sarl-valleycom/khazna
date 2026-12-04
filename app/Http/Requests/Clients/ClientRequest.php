<?php

namespace App\Http\Requests\Clients;

use App\Enums\ClientKind;
use App\Enums\ClientSource;
use App\Enums\DatePrecision;
use App\Enums\Language;
use App\Models\Client;
use App\Rules\ValidAlgerianPhone;
use App\Support\AlgerianDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClientRequest extends FormRequest
{
    /**
     * Digits each legal identifier has, once spaces, dots and dashes are taken out
     * ([min, max]), and what to say when it does not fit. An NIF has 15 digits; some
     * older ones have 20.
     */
    private const DIGITS = [
        'nif' => [15, 20, 'The NIF is 15 digits (20 for some older ones).'],
        'nis' => [15, 15, 'The NIS is 15 digits.'],
        'ai' => [11, 11, 'The AI (article d\'imposition) is 11 digits.'],
        'rib' => [20, 20, 'The RIB is 20 digits.'],
    ];

    /** A domain with at least one dot, with or without http(s):// and a path: example.dz, https://www.example.dz/contact. */
    private const WEBSITE = '/^(https?:\/\/)?[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)+(:\d{1,5})?([\/?#]\S*)?$/iu';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the name is required: a client is often created from a phone call, and a made-up
     * value is worse than an empty one (the Data quality page lists what is missing).
     *
     * A phone, website or legal identifier saved before these checks existed is sent back
     * as it is by the edit form: unchanged, it is left out instead of refused, so the other
     * fields can still be saved.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $self = $this->route('client');
        $client = $self instanceof Client ? $self : null;
        $notSelf = $client !== null ? Rule::notIn([$client->id]) : 'nullable';
        $legal = $this->user()?->can('viewLegal', Client::class) ?? false;

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['sometimes', Rule::enum(ClientKind::class)],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:255'],
            'phone' => $this->unchanged('phone', $client) ? ['exclude'] : ['nullable', 'string', new ValidAlgerianPhone],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'wilaya' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:255'],
            'website' => $this->unchanged('website', $client) ? ['exclude'] : ['nullable', 'string', 'max:255', 'regex:'.self::WEBSITE],
            'preferred_language' => ['sometimes', Rule::enum(Language::class)],
            'industry' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', Rule::enum(ClientSource::class)],
            'referred_by_client_id' => [
                // Only a referral has a referrer: a stale choice left in the form is not checked (ClientAttributes clears it).
                Rule::excludeIf(fn (): bool => $this->has('source') && $this->input('source') !== ClientSource::Referral->value),
                'nullable', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at'), $notSelf,
            ],
            'parent_id' => [
                'nullable', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at'), $notSelf,
                // A ↔ B: each the other's group.
                function (string $attribute, mixed $value, Closure $fail) use ($client): void {
                    if ($client !== null && is_numeric($value)
                        && Client::query()->whereKey((int) $value)->where('parent_id', $client->id)->exists()) {
                        $fail(__('That client is part of this one\'s group, so it cannot also be its group.'));
                    }
                },
            ],
            'client_since' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::todayString()],
            'client_since_precision' => ['nullable', 'required_with:client_since', Rule::in([DatePrecision::Day->value, DatePrecision::Month->value, DatePrecision::Year->value])],
            'rc' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50', 'distinct'],
        ];

        foreach (self::DIGITS as $field => [$min, $max, $message]) {
            $rules[$field] = ['nullable', 'string', 'max:32', self::digits($min, $max, $message)];
        }

        foreach (Client::LEGAL_FIELDS as $field) {
            // Someone without access to legal identifiers never changes them (ClientAttributes
            // leaves them out), so what they send is not checked either.
            if (! $legal || $this->unchanged($field, $client)) {
                $rules[$field] = ['exclude'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'website.regex' => __('Enter a website like example.dz or https://www.example.dz.'),
            'referred_by_client_id.not_in' => __('A client cannot refer itself.'),
            'parent_id.not_in' => __('A client cannot be its own group.'),
            'client_since.before_or_equal' => __('"Client since" cannot be in the future.'),
            'client_since_precision.required_with' => __('Say how precisely the date is known.'),
        ];
    }

    /** The value saved on the client, sent back as it is. */
    private function unchanged(string $field, ?Client $client): bool
    {
        $stored = $client?->getAttribute($field);
        $sent = $this->input($field);

        return is_string($stored) && $stored !== '' && is_string($sent) && trim($sent) === $stored;
    }

    /** Digits only, once the spaces, dots and dashes people type between groups are taken out. */
    private static function digits(int $min, int $max, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($min, $max, $message): void {
            $digits = is_string($value) ? (preg_replace('/[\s.\-]+/', '', $value) ?? '') : '';
            $length = strlen($digits);

            if (! ctype_digit($digits) || $length < $min || $length > $max) {
                $fail(__($message).' '.__('Use digits only; spaces are fine.'));
            }
        };
    }
}

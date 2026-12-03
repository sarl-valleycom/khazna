<?php

namespace App\Http\Requests\Clients;

use App\Enums\ClientKind;
use App\Enums\ClientSource;
use App\Enums\DatePrecision;
use App\Enums\Language;
use App\Models\Client;
use App\Rules\ValidAlgerianPhone;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the name is required: a client is often created from a phone call, and a made-up
     * value is worse than an empty one (the Data quality page lists what is missing).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $self = $this->route('client');
        $notSelf = $self instanceof Client ? Rule::notIn([$self->id]) : 'nullable';

        return [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['sometimes', Rule::enum(ClientKind::class)],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', new ValidAlgerianPhone],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'wilaya' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'preferred_language' => ['sometimes', Rule::enum(Language::class)],
            'industry' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', Rule::enum(ClientSource::class)],
            'referred_by_client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at'), $notSelf],
            'parent_id' => [
                'nullable', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at'), $notSelf,
                // A ↔ B: each the other's group.
                function (string $attribute, mixed $value, \Closure $fail) use ($self): void {
                    if ($self instanceof Client && is_numeric($value)
                        && Client::query()->whereKey((int) $value)->where('parent_id', $self->id)->exists()) {
                        $fail(__('That client is part of this one\'s group, so it cannot also be its group.'));
                    }
                },
            ],
            'client_since' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::todayString()],
            'client_since_precision' => ['nullable', 'required_with:client_since', Rule::in([DatePrecision::Day->value, DatePrecision::Month->value, DatePrecision::Year->value])],
            'nif' => ['nullable', 'string', 'max:32'],
            'nis' => ['nullable', 'string', 'max:32'],
            'rc' => ['nullable', 'string', 'max:32'],
            'ai' => ['nullable', 'string', 'max:32'],
            'rib' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'referred_by_client_id.not_in' => __('A client cannot refer itself.'),
            'parent_id.not_in' => __('A client cannot be its own group.'),
            'client_since.before_or_equal' => __('"Client since" cannot be in the future.'),
            'client_since_precision.required_with' => __('Say how precisely the date is known.'),
        ];
    }
}

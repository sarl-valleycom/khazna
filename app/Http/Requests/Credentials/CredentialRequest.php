<?php

namespace App\Http\Requests\Credentials;

use App\Enums\CredentialKind;
use App\Enums\CredentialOwner;
use App\Enums\CredentialSensitivity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A credential's fields. On creation the secret comes too; on edit it is not accepted: a new
 * secret goes through "Change secret" (VLT-06). The secret is never flashed back to the
 * session on a validation error (bootstrap/app.php, dontFlash).
 */
class CredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * People type a panel's address the way they read it ("cpanel.example.dz"), so a bare host
     * gets https:// in front. Anything that names another scheme is left alone for the rule
     * below to refuse: the address is shown as a link, and javascript: or data: must never be one.
     */
    protected function prepareForValidation(): void
    {
        $url = $this->input('url');

        if (! is_string($url) || trim($url) === '') {
            return;
        }

        $url = trim($url);
        // "host:2083" is a host and a port, not a scheme; "javascript:…" or "ftp://…" is a scheme.
        $hasScheme = str_contains($url, '://') || preg_match('/^[a-z][a-z0-9+.\-]*:(?!\d+(\/|$))/i', $url) === 1;

        $this->merge(['url' => $hasScheme ? $url : 'https://'.$url]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'secret.required' => __('Enter the secret, or generate one.'),
            'url.url' => __('Enter a web address that starts with http:// or https://, like https://cpanel.example.dz.'),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'label' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::enum(CredentialKind::class)],
            'service_id' => ['nullable', 'integer'],
            'url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'username' => ['nullable', 'string', 'max:255'],
            'owner' => ['required', Rule::enum(CredentialOwner::class)],
            'sensitivity' => ['required', Rule::enum(CredentialSensitivity::class)],
            'rotate_every_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'secret' => $creating ? ['required', 'string', 'max:16000'] : ['prohibited'],
        ];
    }
}

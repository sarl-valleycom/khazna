<?php

namespace App\Http\Controllers\Vault;

use App\Actions\Credentials\ChangeCredentialSecret;
use App\Actions\Credentials\CreateCredential;
use App\Actions\Credentials\CredentialInput;
use App\Actions\Credentials\RemoveCredential;
use App\Actions\Credentials\RevealCredential;
use App\Actions\Credentials\RevealRefused;
use App\Actions\Credentials\UpdateCredential;
use App\Http\Controllers\Controller;
use App\Http\Requests\Credentials\CredentialRequest;
use App\Models\Client;
use App\Models\Credential;
use App\Support\Vault\VaultCipher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Credentials on a client or service (VLT-05, VLT-06) and revealing one (VLT-09). */
class CredentialController extends Controller
{
    public function store(CredentialRequest $request, Client $client, CreateCredential $create, VaultCipher $cipher): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorize('create', Credential::class);
        $this->ensureConfigured($cipher);

        $validated = $request->validated();
        $create->handle($this->actor($request), $client, CredentialInput::attributes($validated, $client), (string) $validated['secret']);

        return back(303)->with('success', __('Credential stored. Its secret is encrypted.'));
    }

    public function update(CredentialRequest $request, Credential $credential, UpdateCredential $update): RedirectResponse
    {
        $this->authorize('update', $credential);

        $credential->load('client');
        $client = $credential->client ?? abort(404);
        $update->handle($this->actor($request), $credential, CredentialInput::attributes($request->validated(), $client));

        return back(303)->with('success', __('Credential updated.'));
    }

    /** "Change secret": its own action, never part of editing (VLT-06). */
    public function secret(Request $request, Credential $credential, ChangeCredentialSecret $change, VaultCipher $cipher): RedirectResponse
    {
        $this->authorize('update', $credential);
        $this->ensureConfigured($cipher);

        $validated = $request->validate(
            ['secret' => ['required', 'string', 'max:16000']],
            ['secret.required' => __('Enter the new secret, or generate one.')],
        );

        $change->handle($this->actor($request), $credential, (string) $validated['secret']);

        return back(303)->with('success', __('Secret changed.'));
    }

    /** Remove: after a service ends, or once handed over to the client (VLT-15, VLT-16). */
    public function destroy(Request $request, Credential $credential, RemoveCredential $remove): RedirectResponse
    {
        $this->authorize('delete', $credential);

        $validated = $request->validate([
            'handover' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $remove->handle($this->actor($request), $credential, (bool) ($validated['handover'] ?? false), $validated['note'] ?? null);

        return back(303)->with('success', __('Credential removed.'));
    }

    /**
     * The secret, as JSON, never in a page's props (VLT-09, VLT-11). The response is not
     * stored by the browser or any proxy.
     */
    public function reveal(Request $request, Credential $credential, RevealCredential $reveal): JsonResponse
    {
        $user = $this->actor($request);
        $reason = $request->input('reason');

        // "check" only asks what is missing before a reveal (two-factor authentication, the
        // password): nothing is revealed, so nothing goes into the access log.
        if ($request->boolean('check')) {
            $blocker = $reveal->blocker($user, $credential, $request->session());

            return $blocker === null
                ? $this->noStore(response()->json(['ready' => true]))
                : $this->refused(new RevealRefused($blocker));
        }

        try {
            $value = $reveal->handle($user, $credential, is_string($reason) ? mb_substr($reason, 0, 500) : null, $request->session());
        } catch (RevealRefused $refused) {
            return $this->refused($refused);
        }

        return $this->noStore(response()->json([
            'value' => $value,
            'showSeconds' => (int) config('vault.show_seconds', 30),
        ]));
    }

    private function refused(RevealRefused $refused): JsonResponse
    {
        return $this->noStore(response()->json(array_filter([
            'message' => $refused->getMessage(),
            'code' => $refused->denial->value,
            'link' => $refused->link(),
            'errors' => $refused->status() === 422 ? ['reason' => [$refused->getMessage()]] : null,
        ], fn (mixed $value): bool => $value !== null), $refused->status()));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    private function ensureConfigured(VaultCipher $cipher): void
    {
        if (! $cipher->configured()) {
            throw ValidationException::withMessages(['secret' => __('The vault is not configured on this server: set VAULT_KEY first.')]);
        }
    }
}

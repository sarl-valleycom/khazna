<?php

namespace App\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The answer to "Forgot your password?", the same whether or not the email has an account.
 * Fortify's own answers differ ("We have emailed…" against "We can't find a user…", or a
 * throttle message only a real account can get), which tells anyone which emails exist.
 * The broker still mails only real accounts; only the reply is the same.
 */
final class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    /** Fortify passes the broker's status; it is not shown, on purpose. */
    public function __construct(public readonly string $status = '') {}

    public static function message(): string
    {
        return __('If that email has an account, we have sent a reset link to it.');
    }

    /** @param  Request  $request */
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => self::message()], 200)
            : back()->with('status', self::message());
    }
}

<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Answers a reset-link request for an unknown or recently emailed address exactly
 * like a successful one, so the page never reveals which emails have accounts.
 */
class PasswordResetLinkNotSentResponse implements FailedPasswordResetLinkRequestResponse
{
    public function __construct(protected string $status) {}

    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     */
    public function toResponse($request)
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => trans(Password::RESET_LINK_SENT)], 200)
            : back()->with('status', trans(Password::RESET_LINK_SENT));
    }
}

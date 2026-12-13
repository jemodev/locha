<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse as FailedPasswordResetLinkRequestResponseContract;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class FailedPasswordResetLinkRequestResponse implements FailedPasswordResetLinkRequestResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return (new SuccessfulPasswordResetLinkRequestResponse(PasswordBroker::RESET_LINK_SENT))
            ->toResponse($request);
    }
}

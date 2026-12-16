<?php

namespace OneToMany\RichBundle\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

trait FailureHandlerTrait
{
    /**
     * Throwing the exception, instead of returning a response, lets the
     * API exception listener format this error like every other response.
     *
     * @see Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface
     *
     * @throws HttpExceptionInterface
     */
    public function onAuthenticationFailure(
        Request $request,
        AuthenticationException $exception,
    ): never {
        throw HttpException::fromStatusCode(Response::HTTP_UNAUTHORIZED, $exception->getMessage(), $exception, code: Response::HTTP_UNAUTHORIZED);
    }
}

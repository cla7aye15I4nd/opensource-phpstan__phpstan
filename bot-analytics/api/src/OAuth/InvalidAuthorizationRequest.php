<?php declare(strict_types = 1);

namespace App\OAuth;

use DomainException;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;
use Symfony\Component\HttpKernel\Attribute\WithLogLevel;

/** The response does not say why, the log does. */
#[WithHttpStatus(Response::HTTP_BAD_REQUEST)]
#[WithLogLevel(LogLevel::WARNING)]
final class InvalidAuthorizationRequest extends DomainException
{
}

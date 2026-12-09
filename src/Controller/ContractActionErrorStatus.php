<?php

namespace ControleOnline\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * HTTP status for a failed contract action (sign / generate).
 *
 * These actions used to answer 200 with an error body, so the UI treated the
 * failure as success (ControleOnline/ui-crm#98, P0 item 4). Business rule
 * failures are thrown as plain exceptions, so they map to 422.
 */
final class ContractActionErrorStatus
{
    public static function for(\Throwable $e): int
    {
        if ($e instanceof HttpExceptionInterface) {
            return $e->getStatusCode();
        }

        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }
}

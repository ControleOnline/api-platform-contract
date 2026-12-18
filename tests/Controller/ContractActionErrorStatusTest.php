<?php

namespace ControleOnline\Contract\Tests\Controller;

use ControleOnline\Controller\ContractActionErrorStatus;
use ControleOnline\Service\SignatureService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Contract sign / generate must not answer 200 on failure (ControleOnline/ui-crm#98, P0 item 4). */
final class ContractActionErrorStatusTest extends TestCase
{
    public function testBusinessFailureIsUnprocessable(): void
    {
        self::assertSame(422, ContractActionErrorStatus::for(new \Exception('Este contrato não tem assinantes')));
    }

    public function testHttpExceptionKeepsItsStatus(): void
    {
        self::assertSame(403, ContractActionErrorStatus::for(new AccessDeniedHttpException()));
    }

    public function testMissingSignatureProviderHasAClearMessage(): void
    {
        foreach ([null, '', '  '] as $providerName) {
            try {
                SignatureService::resolveFactoryClass($providerName);
                self::fail('Expected a missing provider error');
            } catch (\Exception $e) {
                self::assertStringContainsString('Nenhum provedor de assinatura configurado', $e->getMessage());
            }
        }
    }

    public function testUnknownSignatureProviderHasAClearMessage(): void
    {
        $this->expectExceptionMessage('O provedor de assinatura "inexistente" não está disponível');

        SignatureService::resolveFactoryClass('inexistente');
    }
}

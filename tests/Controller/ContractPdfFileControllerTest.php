<?php

namespace ControleOnline\Contract\Tests\Controller;

use ControleOnline\Controller\ContractPdfFileController;
use ControleOnline\Entity\Contract;
use ControleOnline\Entity\Model;
use ControleOnline\Entity\People;
use PHPUnit\Framework\TestCase;

/** Proposal / contract PDF attached to a commercial request (app-community#1774). */
final class ContractPdfFileControllerTest extends TestCase
{
    public function testOnlyPeopleOfTheContractCompanyGetTheFile(): void
    {
        self::assertTrue(ContractPdfFileController::canAccess($this->people(1), [$this->people(3), $this->people(1)]));
        self::assertFalse(ContractPdfFileController::canAccess($this->people(1), [$this->people(3)]));
        self::assertFalse(ContractPdfFileController::canAccess($this->people(1), []));
    }

    public function testLabelFollowsTheModelContext(): void
    {
        self::assertSame('Proposta', ContractPdfFileController::label($this->contract('proposal')));
        self::assertSame('Contrato', ContractPdfFileController::label($this->contract('contract')));
    }

    private function people(int $id): People
    {
        $people = $this->createStub(People::class);
        $people->method('getId')->willReturn($id);

        return $people;
    }

    private function contract(string $context): Contract
    {
        $model = $this->createStub(Model::class);
        $model->method('getContext')->willReturn($context);
        $contract = $this->createStub(Contract::class);
        $contract->method('getContractModel')->willReturn($model);

        return $contract;
    }
}

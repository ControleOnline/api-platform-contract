<?php

namespace ControleOnline\Controller;

use ControleOnline\Entity\Contract;
use ControleOnline\Entity\File;
use ControleOnline\Entity\People;
use ControleOnline\Service\ContractService;
use ControleOnline\Service\PeopleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /contracts/{id}/pdf-file — the proposal / contract as a PDF file, to be attached to a commercial
 * request and sent to the customer like any attachment (app-community#1774). The document is rendered
 * again from its model, so it carries the current products. Only for people of the contract's company.
 */
class ContractPdfFileController
{
    public function __construct(
        private EntityManagerInterface $em,
        private ContractService $contract,
        private PeopleService $peopleService,
    ) {}

    public function __invoke(Contract $data): Response
    {
        $provider = $data->getProvider();
        if (!$provider instanceof People || !self::canAccess($provider, $this->peopleService->getMyCompanies())) {
            return new JsonResponse(['error' => 'Contrato não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        try {
            $this->contract->genetateFromModel($data);
            $label = self::label($data);
            $file = new File();
            $file->setFileType('application');
            $file->setExtension('pdf');
            $file->setContent($this->contract->getContractPDFContent($data));
            $file->setFileName(sprintf('%s-%d.pdf', $label, $data->getId()));
            $file->setPeople($provider);
            $file->setContext((string) ($data->getContractModel()?->getContext() ?: 'contract'));
            $this->em->persist($file);
            $this->em->flush();

            return new JsonResponse([
                'file_id' => $file->getId(),
                'name' => $file->getFileName(),
                'label' => sprintf('%s #%d', $label, $data->getId()),
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Não foi possível gerar o PDF: ' . $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public static function label(Contract $contract): string
    {
        return $contract->getContractModel()?->getContext() === 'proposal' ? 'Proposta' : 'Contrato';
    }

    /** @param iterable<People> $companies */
    public static function canAccess(People $provider, iterable $companies): bool
    {
        foreach ($companies as $company) {
            if ($company instanceof People && (int) $company->getId() === (int) $provider->getId()) {
                return true;
            }
        }

        return false;
    }
}

<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\People;
use ControleOnline\Entity\Contract;
use App\Library\Provider\Signature\Document;
use App\Library\Provider\Signature\Signer;
use Doctrine\ORM\EntityManagerInterface;
use App\Library\Provider\Signature\SignatureFactory;
use ControleOnline\Entity\Config;
use ControleOnline\Entity\Status;
use ControleOnline\Service\ContractService;
use ControleOnline\Service\PeopleRoleService;
use Exception;

class SignatureService
{
    protected $request;
    protected $signatureProvider;
    public function __construct(
        private EntityManagerInterface $manager,
        private PeopleRoleService $peopleRoleService,
        private ContractService $contractService,
        private StatusService $statusService
    ) {}


    public function sign(Contract $data)
    {
        // Products can change after the draft was generated; sign the current version.
        $this->contractService->genetateFromModel($data);

        // Resolve the provider first: without one the contract must not be
        // flagged as "Waiting Signature" (ControleOnline/ui-crm#98, P0 item 4).
        $this->signatureProvider = $this->getFactory($data);

        $data->setStatus(
            $this->statusService->discoveryStatus(
                'pending',
                'Waiting Signature',
                'contract'
            )
        );

        $document = ($this->signatureProvider->createDocument())
            ->setFileName(
                sprintf('Contrato-%s', $this->getContractContractorSignerName($data))
            )
            ->setContent(
                $this->contractService->getContractPDFContent($data)
            )
            ->setDeadlineAt(
                (new \DateTime('now'))
                    ->add(new \DateInterval('P7D'))
                    ->format('c')
            );

        $data->setDocKey($document->getKey());
        $this->addDocumentSignersFromContract($document, $data);
        $this->signatureProvider->saveDocument($document);

        $this->manager->persist($data);
        $this->manager->flush();
        return $data;
    }


    private function getProviderConfig(string $providerName): ?array
    {

        $myCompany = $this->peopleRoleService->getMainCompany();
        if ($myCompany instanceof People) {

            return $this->manager->getRepository(Config::class)
                ->getKeyValuesByPeople(
                    $myCompany,
                    strtolower($providerName)
                );
        }

        throw new \Exception('Company not found');
    }

    private function getDefaultProviderFromConfig(Contract $data): ?string
    {
        $myCompany = $data->getProvider();


        if ($myCompany instanceof People) {
            $configs = $this->manager->getRepository(Config::class)
                ->getKeyValuesByPeople(
                    $myCompany,
                    'provider'
                );

            if ($configs === null) {
                return null;
            }

            return isset($configs['provider-signature']) ?
                $configs['provider-signature'] : null;
        }

        throw new \Exception('Company not found');
    }

    private function getFactory(Contract $data): SignatureFactory
    {
        $providerName =
            $this->getDefaultProviderFromConfig($data);

        $provider = self::resolveFactoryClass($providerName);

        return new $provider(
            $this->getProviderConfig($providerName)
        );
    }

    /**
     * Factory class for the company signature provider (`provider-signature`
     * config, managed in the MANAGER app). Fails with a message the seller
     * can act on instead of a technical "factory not found".
     */
    public static function resolveFactoryClass(?string $providerName): string
    {
        $providerName = trim((string) $providerName);
        if ($providerName === '') {
            throw new Exception(
                'Nenhum provedor de assinatura configurado para a empresa. '
                    . 'Peça ao gestor para configurá-lo no app MANAGER.'
            );
        }

        $provider = sprintf(
            '\\App\\Library\\Provider\\Signature\\%s\\Factory',
            ucfirst(strtolower($providerName))
        );

        if (!class_exists($provider)) {
            throw new Exception(sprintf(
                'O provedor de assinatura "%s" não está disponível. '
                    . 'Peça ao gestor para revisar a configuração no app MANAGER.',
                $providerName
            ));
        }

        return $provider;
    }

    protected function addDocumentSignersFromContract(Document $document, Contract $contract)
    {
        if ($contract->getPeoples()->isEmpty()) {
            throw new Exception('Este contrato não tem assinantes');
        }

        $document->addSigner(
            $this->getSignerFromPeople($contract->getContractModel()->getSigner(), 'responsável')
        );

        $contractParticipants = $contract->getPeoples();
        foreach ($contractParticipants as $participant) {
            $document->addSigner(
                $this->getSignerFromPeople($participant->getPeople(), $participant->getpeopleType())
            );
        }
    }

    protected function getContractContractorSignerName(Contract $contract): string
    {
        $contractPayers = $contract->getPeoples()
            ->filter(function ($contractPeople) {
                return $contractPeople->getPeopleType() == 'Contractor';
            });
        if ($contractPayers->isEmpty()) {
            throw new Exception(
                'Devem existir pelo menos 1 assinante como contratante'
            );
        }

        return $contractPayers->first()->getPeople()->getFullName();
    }


    protected function getSignerFromPeople(People $people, string $role): Signer
    {
        $signer = $this->signatureProvider->createSigner();

        $signer->setKey($people->getId());
        $signer->setName($people->getFullName());

        if (($email = $people->getOneEmail()) === null) {
            throw new Exception(
                sprintf('O %s "%s" não possui um email', $role, $people->getFullName())
            );
        }

        $signer->setEmail($email->getEmail());

        if ($people->getPeopleType() == 'F') {
            $signer->setHasCPF(true);

            if (($document = $people->getOneDocument()) === null) {
                throw new Exception(
                    sprintf('O %s "%s" não possui um CPF/CNPJ', $role, $people->getFullName())
                );
            }

            $signer->setCPF($document->getDocument());
            if (($birthday = $people->getBirthdayAsString()) === null) {
                throw new Exception(
                    sprintf(
                        'O %s "%s" não tem data de nascimento definida',
                        $role,
                        $people->getFullName()
                    )
                );
            }

            $signer->setBirthday($birthday);
        }

        return $signer;
    }
}

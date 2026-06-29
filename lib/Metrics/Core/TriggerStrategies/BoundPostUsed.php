<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Framework\Events\PostVisited;
use Siren\Vendor\PHPNomad\Framework\Interfaces\PageAuthorResolver;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Engagements\Core\Locators\CollaboratorFromMappingTable;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\Translations\Core\Services\TranslationService;

class BoundPostUsed implements MetricTriggerStrategy
{
    protected CollaboratorLocatorService $collaboratorLocatorService;
    protected LoggerStrategy $logger;
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected MetricTriggerService $metricTriggerService;
    protected PageAuthorResolver $pageAuthorResolver;
    protected CollaboratorFromMappingTable $collaboratorFromMappingTable;
    protected CurrentUserResolverStrategy $currentUserStrategy;
    protected TranslationService $translator;

    public function __construct(
        LoggerStrategy                 $logger,
        CollaboratorLocatorService $locatorService,
        PageAuthorResolver $pageAuthorResolver,
        CollaboratorFromMappingTable $collaboratorFromMappingTable,
        CollaboratorActiveDistributorService $activeDistributorService,
        MetricTriggerService $metricTriggerService,
        CurrentUserResolverStrategy $currentUserStrategy,
        TranslationService $translator
    )
    {
        $this->currentUserStrategy = $currentUserStrategy;
        $this->collaboratorFromMappingTable = $collaboratorFromMappingTable;
        $this->pageAuthorResolver = $pageAuthorResolver;
        $this->metricTriggerService = $metricTriggerService;
        $this->activeDistributorService = $activeDistributorService;
        $this->logger = $logger;
        $this->collaboratorLocatorService = $locatorService;
        $this->translator = $translator;
    }

    public function getName(): string
    {
        return $this->translator->translate('Blog Post Visited');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Triggers a metric when someone visits a website written by the collaborator.');
    }

    public function getTriggeringEvents(): array
    {
        return [PostVisited::class];
    }

    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        if (!$event instanceof PostVisited) {
            return [];
        }

        $author = $this->pageAuthorResolver->getAuthor($event->getPostId());

        if(!$author){
            return [];
        }

        $collaborator = $this->collaboratorLocatorService->locateUsing(
            $this->collaboratorFromMappingTable->setExternalId($author->getId())->setExternalType('user')
        );

        $result = [];
        if ($collaborator) {
            $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaborator->getId());

            foreach ($distributors as $distributor) {
                /** @var Distributor $distributor */
                $result = array_merge(
                    $result,
                    $this->metricTriggerService->triggerMetrics(
                        $distributor, $collaborator, $this->getId()
                    )
                );
            }
        }

        return $result;
    }

    /** @inheritDoc */
    public static function getId(): string
    {
        return 'boundPostUsed';
    }
}
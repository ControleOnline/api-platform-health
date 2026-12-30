<?php

namespace ControleOnline\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Service\HealthCurrentPeople;
use Doctrine\ORM\QueryBuilder;

/**
 * Health data is private: rows are visible only to the person that owns them, for any role.
 */
class HealthSecurityExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    private const SCOPED = [HealthDevice::class, HealthMetric::class];

    public function __construct(private readonly HealthCurrentPeople $currentPeople)
    {
    }

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->apply($queryBuilder, $resourceClass);
    }

    public function applyToItem(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->apply($queryBuilder, $resourceClass);
    }

    private function apply(QueryBuilder $queryBuilder, string $resourceClass): void
    {
        if (!in_array($resourceClass, self::SCOPED, true)) {
            return;
        }

        $rootAlias = $queryBuilder->getRootAliases()[0];
        $people = $this->currentPeople->find();

        if ($people === null) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $queryBuilder
            ->andWhere(sprintf('%s.people = :health_current_people', $rootAlias))
            ->setParameter('health_current_people', $people);
    }
}

<?php

namespace ControleOnline\Repository;

use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class HealthMetricRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HealthMetric::class);
    }

    /**
     * @return array<string, HealthMetric> keyed by "type|externalId"
     */
    public function findByExternalIds(People $people, array $externalIds): array
    {
        if ($externalIds === []) {
            return [];
        }

        $metrics = $this->createQueryBuilder('metric')
            ->andWhere('metric.people = :people')
            ->andWhere('metric.externalId IN (:externalIds)')
            ->setParameter('people', $people)
            ->setParameter('externalIds', array_values(array_unique($externalIds)))
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($metrics as $metric) {
            $indexed[$metric->getType() . '|' . $metric->getExternalId()] = $metric;
        }

        return $indexed;
    }
}

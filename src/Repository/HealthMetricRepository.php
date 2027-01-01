<?php

namespace ControleOnline\Repository;

use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Service\HealthClock;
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

    public function latest(People $people, string $type, ?\DateTimeImmutable $before = null): ?HealthMetric
    {
        $query = $this->createQueryBuilder('metric')
            ->andWhere('metric.people = :people')
            ->andWhere('metric.type = :type')
            ->setParameter('people', $people)
            ->setParameter('type', $type)
            ->orderBy('metric.measuredAt', 'DESC')
            ->addOrderBy('metric.id', 'DESC')
            ->setMaxResults(1);

        if ($before !== null) {
            $query->andWhere('metric.measuredAt < :before')->setParameter('before', HealthClock::toStorage($before));
        }

        return $query->getQuery()->getOneOrNullResult();
    }

    /**
     * @return list<HealthMetric> started in [from, to)
     */
    public function startedBetween(People $people, array $types, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('metric')
            ->andWhere('metric.people = :people')
            ->andWhere('metric.type IN (:types)')
            ->andWhere('metric.measuredAt >= :from')
            ->andWhere('metric.measuredAt < :to')
            ->setParameter('people', $people)
            ->setParameter('types', $types)
            ->setParameter('from', HealthClock::toStorage($from))
            ->setParameter('to', HealthClock::toStorage($to))
            ->getQuery()
            ->getResult();
    }

    /**
     * Frees measurements that were only read, for long periods.
     *
     * @param list<HealthMetric> $metrics
     */
    public function release(array $metrics): void
    {
        foreach ($metrics as $metric) {
            $this->getEntityManager()->detach($metric);
        }
    }
}

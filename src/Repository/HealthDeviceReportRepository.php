<?php

namespace ControleOnline\Repository;

use ControleOnline\Entity\HealthDeviceReport;
use ControleOnline\Entity\People;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class HealthDeviceReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HealthDeviceReport::class);
    }

    public function keepNewest(People $people, int $count): void
    {
        $ids = $this->createQueryBuilder('report')
            ->select('report.id')
            ->andWhere('report.people = :people')
            ->setParameter('people', $people)
            ->orderBy('report.id', 'DESC')
            ->setFirstResult($count)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();
        if ($ids === []) {
            return;
        }

        $this->getEntityManager()
            ->createQuery('DELETE FROM ' . HealthDeviceReport::class . ' report WHERE report.people = :people AND report.id <= :last')
            ->setParameter('people', $people)
            ->setParameter('last', $ids[0])
            ->execute();
    }
}

<?php

namespace ControleOnline\Repository;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\People;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class HealthDeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HealthDevice::class);
    }

    /**
     * @return list<HealthDevice>
     */
    public function findSynced(People $people): array
    {
        return $this->createQueryBuilder('device')
            ->andWhere('device.people = :people')
            ->andWhere('device.lastSyncAt IS NOT NULL')
            ->setParameter('people', $people)
            ->orderBy('device.lastSyncAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}

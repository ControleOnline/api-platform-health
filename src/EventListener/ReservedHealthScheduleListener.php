<?php

namespace ControleOnline\EventListener;

use ControleOnline\Doctrine\Filter\PrivateHealthScheduleFilter;
use ControleOnline\Entity\PeopleSchedule;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Nobody writes in the health log of a person through /people_schedules: HealthLogStore does not use the ORM.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ReservedHealthScheduleListener
{
    public function onFlush(OnFlushEventArgs $event): void
    {
        $unit = $event->getObjectManager()->getUnitOfWork();
        foreach ([...$unit->getScheduledEntityInsertions(), ...$unit->getScheduledEntityUpdates()] as $entity) {
            if ($entity instanceof PeopleSchedule && str_starts_with(strtolower($entity->getContext()), PrivateHealthScheduleFilter::PREFIX)) {
                throw new AccessDeniedHttpException('This context is reserved');
            }
        }
    }
}

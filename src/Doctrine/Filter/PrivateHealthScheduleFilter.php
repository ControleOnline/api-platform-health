<?php

namespace ControleOnline\Doctrine\Filter;

use ControleOnline\Entity\PeopleSchedule;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * people_schedule is the agenda of the companies for the rest of the platform, and staff can list and change it.
 * Always on, this filter leaves the health log of a person out of every ORM query; HealthLogStore is the only way
 * to it.
 */
final class PrivateHealthScheduleFilter extends SQLFilter
{
    public const PREFIX = 'health_';

    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return $targetEntity->getName() === PeopleSchedule::class
            ? sprintf("LEFT(%s.context, %d) <> '%s'", $targetTableAlias, strlen(self::PREFIX), self::PREFIX)
            : '';
    }
}

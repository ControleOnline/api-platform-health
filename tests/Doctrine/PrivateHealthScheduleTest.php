<?php

namespace ControleOnline\Tests\Doctrine;

use ControleOnline\Doctrine\Filter\PrivateHealthScheduleFilter;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\PeopleSchedule;
use ControleOnline\EventListener\ReservedHealthScheduleListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class PrivateHealthScheduleTest extends TestCase
{
    public function testTheAgendaOfThePlatformLeavesTheHealthLogOut(): void
    {
        $filter = new PrivateHealthScheduleFilter($this->createStub(EntityManagerInterface::class));

        self::assertSame("LEFT(t.context, 7) <> 'health_'", $filter->addFilterConstraint(new ClassMetadata(PeopleSchedule::class), 't'));
        self::assertSame('', $filter->addFilterConstraint(new ClassMetadata(HealthMetric::class), 't'));
    }

    public function testNobodyWritesInTheHealthLogThroughTheAgenda(): void
    {
        $this->flush([(new PeopleSchedule())->setContext('work')], []);
        foreach ([[[(new PeopleSchedule())->setContext('health_log')], []], [[], [(new PeopleSchedule())->setContext('HEALTH_plan_protocol')]]] as [$new, $changed]) {
            try {
                $this->flush($new, $changed);
                self::fail('Accepted');
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function flush(array $new, array $changed): void
    {
        $unit = $this->createStub(UnitOfWork::class);
        $unit->method('getScheduledEntityInsertions')->willReturn($new);
        $unit->method('getScheduledEntityUpdates')->willReturn($changed);
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getUnitOfWork')->willReturn($unit);

        (new ReservedHealthScheduleListener())->onFlush(new OnFlushEventArgs($manager));
    }
}

<?php

namespace ControleOnline\Tests\Doctrine;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ControleOnline\Doctrine\Extension\HealthSecurityExtension;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Service\HealthCurrentPeople;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class HealthSecurityExtensionTest extends TestCase
{
    public function testScopesToAuthenticatedPerson(): void
    {
        $people = new People();
        $builder = $this->builder();
        $builder->expects(self::once())->method('andWhere')->with('o.people = :health_current_people')->willReturnSelf();
        $builder->expects(self::once())->method('setParameter')->with('health_current_people', $people)->willReturnSelf();

        $this->extension($people)->applyToCollection($builder, $this->createStub(QueryNameGeneratorInterface::class), HealthMetric::class);
    }

    public function testReturnsNothingWithoutPerson(): void
    {
        $builder = $this->builder();
        $builder->expects(self::once())->method('andWhere')->with('1 = 0')->willReturnSelf();
        $builder->expects(self::never())->method('setParameter');

        $this->extension(null)->applyToItem($builder, $this->createStub(QueryNameGeneratorInterface::class), HealthMetric::class, ['id' => 1]);
    }

    public function testIgnoresOtherResources(): void
    {
        $builder = $this->builder();
        $builder->expects(self::never())->method('andWhere');

        $this->extension(new People())->applyToCollection($builder, $this->createStub(QueryNameGeneratorInterface::class), People::class);
    }

    private function builder(): QueryBuilder
    {
        $builder = $this->createMock(QueryBuilder::class);
        $builder->method('getRootAliases')->willReturn(['o']);

        return $builder;
    }

    private function extension(?People $people): HealthSecurityExtension
    {
        $currentPeople = $this->createStub(HealthCurrentPeople::class);
        $currentPeople->method('find')->willReturn($people);

        return new HealthSecurityExtension($currentPeople);
    }
}

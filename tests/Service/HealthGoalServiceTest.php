<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthGoal;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthGoalRepository;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthGoalService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HealthGoalServiceTest extends TestCase
{
    private array $persisted = [];

    public function testFirstUpdateCreatesTheGoalOfTheAuthenticatedPerson(): void
    {
        $people = new People();
        $goals = $this->service($people, null)->update(['weight' => 78.5, 'steps' => '10000', 'people' => 99]);

        self::assertSame(['weight' => 78.5, 'steps' => 10000, 'calories' => null], $goals);
        self::assertCount(1, $this->persisted);
        self::assertSame($people, $this->persisted[0]->getPeople());
    }

    public function testAbsentKeepsAndNullClears(): void
    {
        $people = new People();
        $goal = (new HealthGoal($people))->setWeight(80.0)->setSteps(9000);

        self::assertSame(['weight' => 80.0, 'steps' => null, 'calories' => 2200], $this->service($people, $goal)->update(['steps' => null, 'calories' => 2200]));
        self::assertSame([], $this->persisted);
    }

    #[DataProvider('invalid')]
    public function testInvalidGoalsAreRejected(array $payload): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service(new People(), null)->update($payload);
    }

    public static function invalid(): iterable
    {
        yield 'empty' => [[]];
        yield 'zero' => [['steps' => 0]];
        yield 'text' => [['weight' => 'thin']];
        yield 'absurd' => [['weight' => 5000]];
    }

    private function service(People $people, ?HealthGoal $goal): HealthGoalService
    {
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });
        $repository = $this->createStub(HealthGoalRepository::class);
        $repository->method('findOneBy')->willReturn($goal);
        $current = $this->createStub(HealthCurrentPeople::class);
        $current->method('get')->willReturn($people);

        return new HealthGoalService($manager, $repository, $current);
    }
}

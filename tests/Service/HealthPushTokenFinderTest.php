<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\People;
use ControleOnline\Service\HealthPushTokenFinder;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class HealthPushTokenFinderTest extends TestCase
{
    public function testReturnsOnlyActAndroidTokensOfThePerson(): void
    {
        $rows = [
            json_encode(['pushTokens' => ['act' => ['android' => ['deviceToken' => 'phone-a', 'peopleId' => 7]]]]),
            json_encode(['pushTokens' => ['act' => ['android' => ['deviceToken' => 'phone-a', 'peopleId' => 7]]]]),
            json_encode(['pushTokens' => ['act' => ['android' => ['deviceToken' => 'other-person', 'peopleId' => 8]]]]),
            json_encode(['pushTokens' => ['act' => ['web' => ['deviceToken' => 'browser', 'peopleId' => 7]]]]),
            json_encode(['pushTokens' => ['manager' => ['android' => ['deviceToken' => 'manager-app', 'peopleId' => 7]]]]),
            'not json',
        ];

        self::assertSame(['phone-a'], $this->finder($rows)->androidTokens($this->people(7)));
    }

    public function testPersonWithoutIdHasNoTokens(): void
    {
        self::assertSame([], $this->finder([])->androidTokens($this->people(null)));
    }

    private function people(?int $id): People
    {
        $people = $this->createStub(People::class);
        $people->method('getId')->willReturn($id);

        return $people;
    }

    private function finder(array $rows): HealthPushTokenFinder
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn($rows);
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return new HealthPushTokenFinder($manager);
    }
}

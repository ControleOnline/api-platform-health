<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\People;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthLogService;
use ControleOnline\Service\HealthLogStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real SQL on an in-memory database. All data is invented.
 */
class HealthLogServiceTest extends TestCase
{
    private Connection $connection;
    private People $current;
    private HealthLogService $log;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Needs pdo_sqlite.');
        }

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $native = $this->connection->getNativeConnection();
        $create = method_exists($native, 'createFunction') ? $native->createFunction(...) : $native->sqliteCreateFunction(...);
        $create('GET_LOCK', static fn (): int => 1, 2);
        $create('RELEASE_LOCK', static fn (): int => 1, 1);
        $create('DATABASE', static fn (): string => 'test', 0);
        $this->connection->executeStatement('CREATE TABLE people_schedule (id INTEGER PRIMARY KEY AUTOINCREMENT, context TEXT, company_id INT NOT NULL, people_id INT NOT NULL, mode TEXT, starts_at TEXT, ends_at TEXT, payload TEXT)');
        $this->connection->executeStatement('CREATE TABLE health_metric (id INTEGER PRIMARY KEY AUTOINCREMENT, people_id INT, type TEXT, value REAL, unit TEXT, measured_at TEXT, source TEXT, external_id TEXT, creation_date TEXT, UNIQUE (people_id, type, external_id))');
        $this->current = self::person(2);
        $people = $this->createStub(HealthCurrentPeople::class);
        $people->method('get')->willReturnCallback(fn (): People => $this->current);
        $this->log = new HealthLogService(new HealthLogStore($this->connection), $people);
    }

    public function testEntryKeepsTextsAndTurnsNumbersIntoMeasures(): void
    {
        $result = $this->save([['externalId' => 'a', 'date' => '2026-12-30', 'time' => '08:30', 'measures' => ['weight' => 80.5, 'waist' => 90], 'glucose' => '95,5', 'food' => ' arroz ']]);
        $entry = $this->log->read($result['items'][0]['id']);

        self::assertSame(['2026-12-30', '08:30', 95.5, 'arroz', null], [$entry['date'], $entry['time'], $entry['glucose'], $entry['food'], $entry['medication']]);
        self::assertSame(['weight' => ['value' => 80.5, 'unit' => 'kg'], 'waist' => ['value' => 90.0, 'unit' => 'cm']], $entry['measures']);
        self::assertSame(['2026-12-30 11:30:00'], $this->connection->fetchFirstColumn('SELECT DISTINCT measured_at FROM health_metric'));
        self::assertSame([[2, 2, 'health_log']], $this->connection->fetchAllNumeric('SELECT people_id, company_id, context FROM people_schedule'));
    }

    public function testGlucoseAsTextIsNotAMeasure(): void
    {
        $result = $this->save([['externalId' => 'a', 'date' => '2026-12-30', 'glucose' => '95 em jejum']]);

        self::assertSame('95 em jejum', $this->log->read($result['items'][0]['id'])['glucose']);
        self::assertSame(0, $this->rows('health_metric'));
    }

    public function testImportingTwiceDoesNotDuplicateAndTwoEntriesFitInOneDay(): void
    {
        $entries = [['externalId' => 'sheet:2026-12-30:1', 'date' => '2026-12-30', 'measures' => ['weight' => 80]], ['externalId' => 'sheet:2026-12-30:2', 'date' => '2026-12-30', 'measures' => ['weight' => 81]]];

        self::assertSame(2, $this->save($entries, 'i1')['created']);
        self::assertSame([0, 2, 0], self::counts($this->save($entries, 'i1')));
        self::assertSame([0, 0, 2], self::counts($this->save($entries, 'i2')));
        self::assertSame([2, 2], [$this->rows('people_schedule'), $this->rows('health_metric')]);
    }

    public function testUndoRemovesTheImportAndNothingElse(): void
    {
        $this->save([['externalId' => 'mine', 'date' => '2026-12-30', 'measures' => ['weight' => 80], 'notes' => 'minha']]);
        $this->save([['externalId' => 'mine', 'date' => '2026-12-30', 'notes' => 'da planilha'], ['externalId' => 'new', 'date' => '2026-12-29', 'measures' => ['waist' => 90, 'hip' => 100]]], 'i1');
        $this->log->savePlans(['importId' => 'i1', 'plans' => [['externalId' => 'p', 'type' => 'training', 'items' => [['weekday' => 1]]]]]);
        $this->connection->insert('health_metric', ['people_id' => 2, 'type' => 'weight', 'value' => 79, 'external_id' => 'ble:1']);

        self::assertSame(['entries' => 1, 'plans' => 1], array_intersect_key($this->log->imports()['imports'][0], ['entries' => 0, 'plans' => 0]));
        self::assertSame(['entries' => 1, 'plans' => 1, 'measures' => 2], $this->log->undoImport('i1'));
        self::assertNull($this->log->undoImport('i1'));
        $left = $this->log->list(null, null, null, null);
        self::assertSame([1, 'minha'], [$left['total'], $left['entries'][0]['notes']]);
        self::assertSame(2, $this->rows('health_metric'));
    }

    public function testImportingAgainKeepsWhatThePersonEdited(): void
    {
        $entry = ['externalId' => 'a', 'date' => '2026-12-30', 'notes' => 'planilha'];
        $this->save([$entry], 'i1');
        $this->save([['notes' => 'corrigido'] + $entry]);

        self::assertSame([0, 0, 1], self::counts($this->save([$entry], 'i1')));
        self::assertSame('corrigido', $this->log->list(null, null, null, null)['entries'][0]['notes']);
        self::assertSame(1, $this->log->undoImport('i1')['entries']);
    }

    public function testSavingAgainReplacesTheMeasures(): void
    {
        $this->save([['externalId' => 'a', 'date' => '2026-12-30', 'measures' => ['weight' => 80, 'waist' => 90]]]);
        $this->save([['externalId' => 'a', 'date' => '2026-12-29', 'measures' => ['weight' => 79]]]);
        $entry = $this->log->list(null, null, null, null)['entries'][0];

        self::assertSame(['2026-12-29', ['weight' => ['value' => 79.0, 'unit' => 'kg']]], [$entry['date'], $entry['measures']]);
    }

    public function testEachPersonReachesOnlyTheirOwn(): void
    {
        $id = $this->save([['externalId' => 'a', 'date' => '2026-12-30', 'measures' => ['weight' => 80]]], 'i1')['items'][0]['id'];
        $plan = $this->log->savePlans(['plans' => [['externalId' => 'p', 'type' => 'protocol', 'items' => [['product' => 'x']]]]])['items'][0]['id'];

        $this->current = self::person(3);
        self::assertNull($this->log->read($id));
        self::assertFalse($this->log->delete($id, false));
        self::assertFalse($this->log->delete($plan, true));
        self::assertNull($this->log->undoImport('i1'));
        self::assertSame([0, [], []], [$this->log->list(null, null, null, null)['total'], $this->log->plans(null, null)['plans'], $this->log->imports()['imports']]);
        self::assertSame(1, $this->save([['externalId' => 'a', 'date' => '2026-12-30', 'notes' => 'b']])['created']);

        $this->current = self::person(2);
        self::assertSame(80.0, $this->log->read($id)['measures']['weight']['value']);
    }

    public function testPeriodAndPages(): void
    {
        $this->save(array_map(static fn (int $day): array => ['externalId' => "d{$day}", 'date' => sprintf('2026-12-%02d', $day), 'time' => '23:59', 'notes' => 'x'], range(1, 10)));
        $page = $this->log->list('2026-12-02', '2026-12-08', '2', '3');

        self::assertSame([7, 2, ['2026-12-05', '2026-12-04', '2026-12-03']], [$page['total'], $page['page'], array_column($page['entries'], 'date')]);
    }

    public function testPlansAreFoundByTypeAndDate(): void
    {
        $plan = static fn (string $id, string $type, ?string $from, ?string $to, array $item): array => ['externalId' => $id, 'type' => $type, 'validFrom' => $from, 'validTo' => $to, 'name' => 'Plano ' . $id, 'items' => [$item]];
        $result = $this->log->savePlans(['plans' => [
            $plan('old', 'meal_plan', '2026-11-01', '2026-11-30', ['product' => 'Arroz', 'quantity' => 100, 'unit' => 'g', 'kcal' => 130]),
            $plan('now', 'meal_plan', '2026-12-01', null, ['product' => 'Batata', 'meal' => 'Almoço']),
            $plan('foods', 'foods', null, null, ['product' => 'Leite', 'base' => '100ml']),
            $plan('bad', 'protocol', null, null, ['product' => 'x', 'dose' => 'segredo']),
        ]]);

        self::assertSame([3, [3]], [$result['created'], array_column($result['errors'], 'index')]);
        self::assertStringNotContainsString('dose', $result['errors'][0]['error']);
        self::assertSame(['now'], array_column($this->log->plans('meal_plan', '2026-12-30')['plans'], 'externalId'));
        self::assertSame(['old'], array_column($this->log->plans('meal_plan', '2026-11-30')['plans'], 'externalId'));
        self::assertSame('Batata', $this->log->plans('meal_plan', '2026-12-30')['plans'][0]['items'][0]['product']);
    }

    #[DataProvider('invalidEntries')]
    public function testRefusesInvalidEntriesWithoutRepeatingThem(array $entry): void
    {
        $result = $this->save([$entry + ['externalId' => 'a', 'date' => '2026-12-30', 'notes' => 'x'], ['externalId' => 'ok', 'date' => '2026-12-30', 'notes' => 'x']]);

        self::assertSame([1, 1], [$result['created'], count($result['errors'])]);
        self::assertStringNotContainsString('segredo', $result['errors'][0]['error']);
        self::assertSame(1, $this->rows('people_schedule'));
    }

    public static function invalidEntries(): iterable
    {
        yield 'future' => [['date' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d')]];
        yield 'impossible date' => [['date' => '2026-02-30']];
        yield 'time' => [['time' => '25:00']];
        yield 'unknown measure' => [['measures' => ['segredo' => 1]]];
        yield 'steps are not a measure' => [['measures' => ['steps' => 100]]];
        yield 'zero' => [['measures' => ['waist' => 0]]];
        yield 'text as measure' => [['measures' => ['waist' => 'segredo']]];
        yield 'above the limit' => [['measures' => ['waist' => 900]]];
        yield 'unknown field' => [['segredo' => 'x']];
        yield 'person' => [['people' => 3]];
        yield 'long text' => [['food' => str_repeat('segredo', 2000)]];
        yield 'no id' => [['externalId' => null]];
        yield 'empty' => [['notes' => ' ']];
    }

    public function testRefusesTooManyEntries(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->save(array_fill(0, 201, []));
    }

    private function save(array $entries, ?string $importId = null): array
    {
        return $this->log->save(['timezone' => 'America/Sao_Paulo', 'entries' => $entries] + ($importId === null ? [] : ['importId' => $importId]));
    }

    private static function counts(array $result): array
    {
        return [$result['created'], $result['updated'], $result['existing']];
    }

    private function rows(string $table): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM {$table}");
    }

    private static function person(int $id): People
    {
        $people = new People();
        (new \ReflectionProperty(People::class, 'id'))->setValue($people, $id);

        return $people;
    }
}

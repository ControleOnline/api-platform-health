<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthDeviceReport;
use ControleOnline\Repository\HealthDeviceReportRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Stores the technical report of a Bluetooth connection for the authenticated person.
 */
class HealthDeviceReportService
{
    public const MAX_BYTES = 65536;
    public const KEPT = 20;
    // Room for the other fields and for whitespace around the report.
    private const MAX_BODY_BYTES = 2 * self::MAX_BYTES;

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly HealthDeviceReportRepository $reports,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    /**
     * @throws \LengthException when it is too big
     * @throws \InvalidArgumentException when a field is invalid; messages never repeat what was sent
     */
    public function store(string $body): HealthDeviceReport
    {
        $people = $this->currentPeople->get();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            throw $this->tooBig();
        }
        // Objects stay objects, so {} does not become [].
        $payload = json_decode($body);
        if (!$payload instanceof \stdClass) {
            throw new \InvalidArgumentException('Invalid JSON body');
        }
        if (!($payload->report ?? null) instanceof \stdClass) {
            throw new \InvalidArgumentException('report must be a JSON object');
        }
        $report = json_encode($payload->report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($report) > self::MAX_BYTES) {
            throw $this->tooBig();
        }

        $entity = new HealthDeviceReport(
            $people,
            $this->text($payload, 'identifier', 191, true),
            $this->text($payload, 'appVersion', 40, true),
            $report,
            $this->text($payload, 'name', 120),
            $this->text($payload, 'model', 80),
            $this->text($payload, 'firmware', 80),
            $this->text($payload, 'handler', 64),
        );
        $this->manager->persist($entity);
        $this->manager->flush();
        $this->reports->keepNewest($people, self::KEPT);

        return $entity;
    }

    private function text(\stdClass $payload, string $field, int $max, bool $required = false): ?string
    {
        $value = $payload->$field ?? null;
        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException(sprintf('%s must be a text', $field));
        }
        $text = trim((string) $value);
        if ($text === '' && $required) {
            throw new \InvalidArgumentException(sprintf('%s is required', $field));
        }
        if (mb_strlen($text) > $max) {
            throw new \InvalidArgumentException(sprintf('%s must have at most %d characters', $field, $max));
        }

        return $text === '' ? null : $text;
    }

    private function tooBig(): \LengthException
    {
        return new \LengthException(sprintf('report must have at most %d bytes', self::MAX_BYTES));
    }
}

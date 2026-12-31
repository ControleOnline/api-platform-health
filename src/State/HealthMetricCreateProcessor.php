<?php

namespace ControleOnline\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Service\HealthClock;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthMetricCatalog;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Manual entry: owner is always the authenticated person, unit comes from the catalog.
 */
final class HealthMetricCreateProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof HealthMetric) {
            return $data;
        }

        $people = $this->currentPeople->get();
        if ($data->getHealthDevice() !== null && $data->getHealthDevice()->getPeople() !== $people) {
            throw new AccessDeniedException('Device belongs to another person');
        }

        try {
            $type = HealthMetricCatalog::normalizeType($data->getType());
            $value = HealthMetricCatalog::normalizeValue($type, $data->getValue());
            $measuredAt = HealthClock::normalize($data->getMeasuredAt(), 'measuredAt');
            $endAt = $data->getEndAt() ? HealthClock::normalize($data->getEndAt(), 'endAt') : null;
            if ($endAt !== null && $endAt < $measuredAt) {
                throw new \InvalidArgumentException('endAt must not be before measuredAt');
            }
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        $data
            ->setPeople($people)
            ->setType($type)
            ->setValue($value)
            ->setUnit(HealthMetricCatalog::unitFor($type))
            ->setMeasuredAt($measuredAt)
            ->setEndAt($endAt)
            ->setSource($data->getHealthDevice()?->getProvider() ?? 'manual');

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}

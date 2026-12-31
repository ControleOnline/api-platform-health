<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthGoal;
use ControleOnline\Repository\HealthGoalRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Goals of the authenticated person. "calories" is the target for the day's total calories.
 */
class HealthGoalService
{
    private const TYPES = ['weight' => 'weight', 'steps' => 'steps', 'calories' => 'total_calories'];

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly HealthGoalRepository $goals,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    public function read(): array
    {
        return $this->toArray($this->goals->findOneBy(['people' => $this->currentPeople->get()]));
    }

    /**
     * Absent keys keep their value; null clears the goal.
     */
    public function update(array $payload): array
    {
        $people = $this->currentPeople->get();
        $values = [];
        foreach (self::TYPES as $key => $type) {
            if (array_key_exists($key, $payload)) {
                $values[$key] = $this->value($key, $type, $payload[$key]);
            }
        }

        if ($values === []) {
            throw new \InvalidArgumentException('Send at least one of: weight, steps, calories');
        }

        $goal = $this->goals->findOneBy(['people' => $people]);
        if (!$goal instanceof HealthGoal) {
            $goal = new HealthGoal($people);
            $this->manager->persist($goal);
        }

        foreach ($values as $key => $value) {
            match ($key) {
                'weight' => $goal->setWeight($value),
                'steps' => $goal->setSteps($value === null ? null : (int) round($value)),
                'calories' => $goal->setCalories($value === null ? null : (int) round($value)),
            };
        }
        $this->manager->flush();

        return $this->toArray($goal);
    }

    private function value(string $key, string $type, mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $number = HealthMetricCatalog::normalizeValue($type, $value);
        if ($number <= 0) {
            throw new \InvalidArgumentException(sprintf('%s must be greater than zero', $key));
        }

        return $number;
    }

    private function toArray(?HealthGoal $goal): array
    {
        return [
            'weight' => $goal?->getWeight(),
            'steps' => $goal?->getSteps(),
            'calories' => $goal?->getCalories(),
        ];
    }
}

<?php

namespace ControleOnline\Entity;

use ControleOnline\Repository\HealthGoalRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Personal targets, one row per person. Exposed only through /health_goals.
 */
#[ORM\Table(name: 'health_goal')]
#[ORM\UniqueConstraint(name: 'health_goal_people_idx', columns: ['people_id'])]
#[ORM\Entity(repositoryClass: HealthGoalRepository::class)]
class HealthGoal
{
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: People::class)]
    #[ORM\JoinColumn(name: 'people_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private People $people;

    #[ORM\Column(name: 'weight', type: 'float', nullable: true)]
    private ?float $weight = null;

    #[ORM\Column(name: 'steps', type: 'integer', nullable: true)]
    private ?int $steps = null;

    #[ORM\Column(name: 'calories', type: 'integer', nullable: true)]
    private ?int $calories = null;

    public function __construct(People $people)
    {
        $this->people = $people;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeople(): People
    {
        return $this->people;
    }

    public function getWeight(): ?float
    {
        return $this->weight;
    }

    public function setWeight(?float $weight): self
    {
        $this->weight = $weight;

        return $this;
    }

    public function getSteps(): ?int
    {
        return $this->steps;
    }

    public function setSteps(?int $steps): self
    {
        $this->steps = $steps;

        return $this;
    }

    public function getCalories(): ?int
    {
        return $this->calories;
    }

    public function setCalories(?int $calories): self
    {
        $this->calories = $calories;

        return $this;
    }
}

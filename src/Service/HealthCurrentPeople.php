<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\People;
use ControleOnline\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class HealthCurrentPeople
{
    public function __construct(private readonly Security $security)
    {
    }

    public function find(): ?People
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->getPeople() : null;
    }

    public function get(): People
    {
        return $this->find() ?? throw new AccessDeniedException('Health data requires an authenticated person');
    }
}

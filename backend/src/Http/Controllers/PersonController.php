<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Service\PersonService;
use InvalidArgumentException;

class PersonController
{
    public function __construct(private PersonService $personService)
    {
    }

    public function getPerson(int $id): array
    {
        if ($id < 1) {
            throw new InvalidArgumentException('Person ID must be positive');
        }

        return $this->personService->getPersonDetails($id);
    }
}

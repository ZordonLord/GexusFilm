<?php

declare(strict_types=1);

namespace App\Repository;

interface UserRoleReaderInterface
{
    public function findRole(int $userId): ?string;
}

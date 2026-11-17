<?php

namespace App\Services\Curriculum\Access;

final class Roles
{
    public const ADMIN = 'ADMIN';
    public const CHAIR = 'Department Chair';
    public const OLOI = 'OLOI';

    public const PERMISSIONS = [
        self::ADMIN => ['curricula.view-all', 'curricula.manage-version', 'curricula.remove', 'curricula.manage-review', 'curricula.manage-access', 'curricula.manage-oad-details'],
        self::CHAIR => ['curricula.view-assigned', 'curricula.create', 'curricula.edit-draft', 'curricula.submit'],
        self::OLOI => ['curricula.view-all', 'curricula.approve', 'curricula.return'],
    ];
}

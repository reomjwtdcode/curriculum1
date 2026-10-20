<?php

namespace App\Services\Curriculum\Access;

final class CurriculumRoles
{
    public const ADMIN = 'ADMIN';
    public const CHAIR = 'Department Chair';
    public const OLOI = 'OLOI';

    public const PERMISSIONS = [
        self::ADMIN => ['curricula.view-approved', 'curricula.revise-approved', 'curricula.manage-access'],
        self::CHAIR => ['curricula.view-assigned', 'curricula.create', 'curricula.edit-draft', 'curricula.submit'],
        self::OLOI => ['curricula.view-all', 'curricula.approve', 'curricula.return'],
    ];
}

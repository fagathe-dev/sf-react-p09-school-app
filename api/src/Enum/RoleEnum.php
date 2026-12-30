<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Rôles (hiérarchie dans config/packages/security.yaml) :
 * ROLE_SUPER_ADMIN > ROLE_ADMIN > ROLE_STUDENT > ROLE_USER.
 */
enum RoleEnum: string
{
    case User = 'ROLE_USER';
    case Student = 'ROLE_STUDENT';
    case Admin = 'ROLE_ADMIN';
    case SuperAdmin = 'ROLE_SUPER_ADMIN';

    public function getLabel(): string
    {
        return match ($this) {
            self::User => 'Utilisateur',
            self::Student => 'Apprenant',
            self::Admin => 'Administrateur',
            self::SuperAdmin => 'Super administrateur',
        };
    }

    /** Rôles administrateur (mode test, imports, configuration). */
    public static function adminRoles(): array
    {
        return [self::Admin->value, self::SuperAdmin->value];
    }
}

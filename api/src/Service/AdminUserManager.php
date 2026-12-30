<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\RoleEnum;
use App\Repository\UserRepository;
use Fagathe\CorePhp\Command\AdminUserManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Pont entre la commande core-php:create-admin-user et l'entité User.
 * L'identifiant de connexion est l'adresse e-mail : le « username » de la commande devient le nom affiché.
 */
final readonly class AdminUserManager implements AdminUserManagerInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function getAdminRoles(): array
    {
        return ['admin' => RoleEnum::Admin->value, 'super_admin' => RoleEnum::SuperAdmin->value];
    }

    public function usernameExists(string $username): bool
    {
        return null !== $this->userRepository->findOneBy(['displayName' => $username]);
    }

    public function emailExists(string $email): bool
    {
        return null !== $this->userRepository->findOneByEmail($email);
    }

    public function createAdmin(string $username, string $email, string $plainPassword, string $role): void
    {
        if ('' === trim($email)) {
            throw new \InvalidArgumentException('L\'adresse e-mail est obligatoire : c\'est l\'identifiant de connexion.');
        }
        $user = (new User($email))
            ->setDisplayName($username)
            ->setRoles([$role])
            ->setIsVerified(true);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $this->userRepository->save($user);
    }
}

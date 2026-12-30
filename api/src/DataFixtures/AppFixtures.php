<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\User;
use App\Entity\UserAvailability;
use App\Enum\AvailabilityPeriodEnum;
use App\Enum\RoleEnum;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Les deux comptes de l'application (e-mail + mot de passe lus dans l'environnement) : un administrateur et
 * un apprenant. Aucun parcours ni acquis prédéfini : chacun passe par l'accueil « Vos acquis » à la
 * première connexion puis choisit ses parcours.
 */
final class AppFixtures extends Fixture implements DependentFixtureInterface
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%env(default::FIXTURES_ADMIN_EMAIL)%')]
        private readonly ?string $adminEmail,
        #[Autowire('%env(default::FIXTURES_ADMIN_PASSWORD)%')]
        private readonly ?string $adminPassword,
        #[Autowire('%env(default::FIXTURES_USER_EMAIL)%')]
        private readonly ?string $userEmail,
        #[Autowire('%env(default::FIXTURES_USER_PASSWORD)%')]
        private readonly ?string $userPassword,
    ) {
    }

    public function getDependencies(): array
    {
        return [ContentFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $admin = $this->createUser($manager, $this->adminEmail ?: 'admin@data-school.local', $this->adminPassword, 'Administrateur', [RoleEnum::Admin->value]);
        $learner = $this->createUser($manager, $this->userEmail ?: 'apprenant@data-school.local', $this->userPassword, 'Apprenant', [RoleEnum::Student->value]);

        // Disponibilités de démonstration : soirs de semaine et samedi matin pour l'apprenant
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            $manager->persist(new UserAvailability($learner, $weekday, AvailabilityPeriodEnum::Evening));
        }
        $manager->persist(new UserAvailability($learner, 6, AvailabilityPeriodEnum::Morning));
        $manager->persist(new UserAvailability($admin, 6, AvailabilityPeriodEnum::FullDay));

        $manager->flush();
    }

    /** @param list<string> $roles */
    private function createUser(ObjectManager $manager, string $email, ?string $plainPassword, string $displayName, array $roles): User
    {
        if (null === $plainPassword || '' === $plainPassword) {
            throw new \RuntimeException(\sprintf('Mot de passe du compte « %s » non défini (variables FIXTURES_*_PASSWORD).', $email));
        }
        $user = (new User($email))
            ->setDisplayName($displayName)
            ->setRoles($roles)
            ->setIsVerified(true);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $manager->persist($user);

        return $user;
    }
}

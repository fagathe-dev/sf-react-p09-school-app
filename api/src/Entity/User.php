<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PriorDiplomaEnum;
use App\Enum\RoleEnum;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Apprenant ou administrateur. Connexion directe par adresse e-mail + mot de passe (JWT, sans SSO ni OTP).
 *
 * Les champs de vérification et de réinitialisation sont prêts pour l'activation du mailer (MAILER_ENABLED) :
 * seules les empreintes SHA-256 des jetons sont stockées, jamais les jetons eux-mêmes.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\Index(name: 'idx_user_fulltext', columns: ['display_name', 'email'], flags: ['fulltext'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[Groups(['user.read'])]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    #[Groups(['user.read'])]
    private string $email;

    #[ORM\Column(length: 120)]
    #[Groups(['user.read'])]
    private string $displayName = '';

    /** @var list<string> */
    #[ORM\Column]
    #[Groups(['user.read'])]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    /** Compte confirmé. Vrai dès l'inscription tant que MAILER_ENABLED=false (aucun blocage de connexion). */
    #[ORM\Column(options: ['default' => false])]
    private bool $isVerified = false;

    /** Empreinte SHA-256 du jeton de confirmation de compte (lien de l'e-mail de bienvenue). */
    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $verificationToken = null;

    /** Empreinte SHA-256 du jeton de réinitialisation du mot de passe (usage unique). */
    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $resetPasswordToken = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resetPasswordExpiresAt = null;

    #[ORM\Column(length: 60)]
    private string $timezone = 'Europe/Paris';

    /** Parcours affiché par défaut dans le LMS (sélecteur de parcours). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $activeTrackSlug = null;

    /** Diplôme comptable déjà obtenu (dispenses officielles), déclaré à l'accueil. */
    #[ORM\Column(length: 20, enumType: PriorDiplomaEnum::class, options: ['default' => 'none'])]
    private PriorDiplomaEnum $priorDiploma = PriorDiplomaEnum::None;

    /**
     * UE dont l'apprenant est dispensé (slugs d'UE, ex. dcg-ue09) : pré-cochées selon le diplôme déclaré,
     * ajustables (une licence ou un autre diplôme ouvre d'autres dispenses).
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $exemptedUnitSlugs = [];

    /** Accueil terminé (acquis déclarés) : null tant que l'apprenant ne l'a pas passé. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $onboardedAt = null;

    #[ORM\Column]
    private int $planningHorizonDays = 14;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $planningGeneratedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    #[ORM\Column]
    #[Groups(['user.read'])]
    private \DateTimeImmutable $createdAt;

    /** Avatar : chemin relatif au dossier uploads/ de l'API (ex. avatars/0193….webp), jamais une URL. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatarPath = null;

    public function __construct(string $email)
    {
        $this->id = Uuid::v7();
        // Adresse insensible à la casse : stockée en minuscules, comparée en minuscules à la connexion
        $this->email = self::normalizeEmail($email);
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = self::normalizeEmail($email);

        return $this;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): static
    {
        $this->displayName = $displayName;

        return $this;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = RoleEnum::User->value;

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function isAdmin(): bool
    {
        return [] !== array_intersect($this->getRoles(), RoleEnum::adminRoles());
    }

    public function addRole(RoleEnum $role): static
    {
        if (!\in_array($role->value, $this->roles, true)) {
            $this->roles[] = $role->value;
        }

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;
        if ($isVerified) {
            $this->verificationToken = null;
        }

        return $this;
    }

    public function getVerificationToken(): ?string
    {
        return $this->verificationToken;
    }

    public function setVerificationToken(?string $hash): static
    {
        $this->verificationToken = $hash;

        return $this;
    }

    public function getResetPasswordToken(): ?string
    {
        return $this->resetPasswordToken;
    }

    public function getResetPasswordExpiresAt(): ?\DateTimeImmutable
    {
        return $this->resetPasswordExpiresAt;
    }

    /** Jeton de réinitialisation : empreinte SHA-256 seule, usage unique, durée limitée. */
    public function setResetPasswordToken(?string $hash, ?\DateTimeImmutable $expiresAt): static
    {
        $this->resetPasswordToken = $hash;
        $this->resetPasswordExpiresAt = $expiresAt;

        return $this;
    }

    public function getAvatarPath(): ?string
    {
        return $this->avatarPath;
    }

    public function setAvatarPath(?string $avatarPath): static
    {
        $this->avatarPath = $avatarPath;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): static
    {
        $this->password = $hashedPassword;

        return $this;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function getPriorDiploma(): PriorDiplomaEnum
    {
        return $this->priorDiploma;
    }

    /** @return list<string> */
    public function getExemptedUnitSlugs(): array
    {
        return $this->exemptedUnitSlugs;
    }

    /** @param list<string> $exemptedUnitSlugs */
    public function setPriorLearning(PriorDiplomaEnum $priorDiploma, array $exemptedUnitSlugs): static
    {
        $this->priorDiploma = $priorDiploma;
        $this->exemptedUnitSlugs = array_values(array_unique(array_map('strval', $exemptedUnitSlugs)));

        return $this;
    }

    /** @return list<string> parcours acquis (diplôme déjà obtenu) */
    public function getAcquiredTrackSlugs(): array
    {
        return $this->priorDiploma->acquiredTrackSlugs();
    }

    public function getOnboardedAt(): ?\DateTimeImmutable
    {
        return $this->onboardedAt;
    }

    public function markOnboarded(\DateTimeImmutable $at): static
    {
        $this->onboardedAt ??= $at;

        return $this;
    }

    public function getActiveTrackSlug(): ?string
    {
        return $this->activeTrackSlug;
    }

    public function setActiveTrackSlug(?string $slug): static
    {
        $this->activeTrackSlug = $slug;

        return $this;
    }

    public function getPlanningHorizonDays(): int
    {
        return $this->planningHorizonDays;
    }

    public function getPlanningGeneratedAt(): ?\DateTimeImmutable
    {
        return $this->planningGeneratedAt;
    }

    public function setPlanningGeneratedAt(?\DateTimeImmutable $at): static
    {
        $this->planningGeneratedAt = $at;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?\DateTimeImmutable $at): static
    {
        $this->lastLoginAt = $at;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function eraseCredentials(): void
    {
    }

    /** Le hachage du mot de passe ne doit pas finir dans la session sérialisée. */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0" . self::class . "\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}

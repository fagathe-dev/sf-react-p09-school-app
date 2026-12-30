<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Contenu importé depuis le Drive : identité = slug, clé primaire UUID v7 immuable.
 *
 * Seul l'import (App\Service\Content\ContentImporter) écrit ces tables : il retrouve la ligne par
 * son slug et la met à jour en place, sans jamais changer l'id ni supprimer (archivage par isActive).
 */
#[ORM\MappedSuperclass]
abstract class AbstractContentEntity
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    protected Uuid $id;

    #[ORM\Column(length: 120, unique: true)]
    protected string $slug;

    #[ORM\Column]
    protected int $position = 0;

    #[ORM\Column(length: 64)]
    protected string $contentHash = '';

    #[ORM\Column]
    protected bool $isActive = true;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $archivedAt = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $contentUpdatedAt = null;

    #[ORM\Column]
    protected \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $updatedAt = null;

    public function __construct(string $slug)
    {
        $this->id = Uuid::v7();
        $this->slug = $slug;
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * Hydrate l'entité à partir des champs canoniques produits par un normaliseur.
     * Les relations (clé `@relations`) sont déjà résolues en entités par l'importeur.
     *
     * @param array<string, mixed> $fields
     */
    abstract public function applyContent(array $fields): void;

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    /** Renommage volontaire (previous_slugs) : seul cas où le slug change, l'id reste le même. */
    public function renameSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getContentHash(): string
    {
        return $this->contentHash;
    }

    public function setContentHash(string $contentHash): static
    {
        $this->contentHash = $contentHash;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function archive(\DateTimeImmutable $at): static
    {
        $this->isActive = false;
        $this->archivedAt = $at;

        return $this;
    }

    public function reactivate(): static
    {
        $this->isActive = true;
        $this->archivedAt = null;

        return $this;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function getContentUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->contentUpdatedAt;
    }

    public function setContentUpdatedAt(?\DateTimeImmutable $contentUpdatedAt): static
    {
        $this->contentUpdatedAt = $contentUpdatedAt;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(\DateTimeImmutable $at): static
    {
        $this->updatedAt = $at;

        return $this;
    }

    /** @param array<string, mixed> $fields */
    protected static function str(array $fields, string $key, string $default = ''): string
    {
        $value = $fields[$key] ?? $default;

        return \is_scalar($value) ? (string) $value : $default;
    }

    /** @param array<string, mixed> $fields */
    protected static function nullableStr(array $fields, string $key): ?string
    {
        $value = $fields[$key] ?? null;

        return \is_scalar($value) && '' !== (string) $value ? (string) $value : null;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<mixed>
     */
    protected static function arr(array $fields, string $key): array
    {
        $value = $fields[$key] ?? [];

        return \is_array($value) ? $value : [];
    }
}

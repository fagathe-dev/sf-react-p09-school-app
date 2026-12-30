<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ContentImportRunRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Trace d'une exécution de l'import de contenu (statistiques, erreurs, avertissements). */
#[ORM\Entity(repositoryClass: ContentImportRunRepository::class)]
class ContentImportRun
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column]
    private \DateTimeImmutable $finishedAt;

    #[ORM\Column(length: 20)]
    private string $mode;

    #[ORM\Column(length: 20)]
    private string $status;

    #[ORM\Column(length: 255)]
    private string $sourceDir;

    #[ORM\Column(length: 20)]
    private string $triggeredBy;

    /** @var array<string, array<string, int>> */
    #[ORM\Column(type: Types::JSON)]
    private array $stats;

    /** @var list<array<string, string>> */
    #[ORM\Column(type: Types::JSON)]
    private array $errors;

    /** @var list<array<string, string>> */
    #[ORM\Column(type: Types::JSON)]
    private array $warnings;

    /**
     * @param array<string, array<string, int>> $stats
     * @param list<array<string, string>>       $errors
     * @param list<array<string, string>>       $warnings
     */
    public function __construct(
        \DateTimeImmutable $startedAt,
        \DateTimeImmutable $finishedAt,
        string $mode,
        string $status,
        string $sourceDir,
        string $triggeredBy,
        array $stats,
        array $errors,
        array $warnings,
    ) {
        $this->id = Uuid::v7();
        $this->startedAt = $startedAt;
        $this->finishedAt = $finishedAt;
        $this->mode = $mode;
        $this->status = $status;
        $this->sourceDir = mb_substr($sourceDir, 0, 255);
        $this->triggeredBy = $triggeredBy;
        $this->stats = $stats;
        $this->errors = \array_slice($errors, 0, 500);
        $this->warnings = \array_slice($warnings, 0, 500);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): \DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getSourceDir(): string
    {
        return $this->sourceDir;
    }

    public function getTriggeredBy(): string
    {
        return $this->triggeredBy;
    }

    /** @return array<string, array<string, int>> */
    public function getStats(): array
    {
        return $this->stats;
    }

    /** @return list<array<string, string>> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /** @return list<array<string, string>> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }
}

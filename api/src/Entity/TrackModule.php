<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TrackModuleRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Liaison ordonnée parcours ↔ module (déclarée dans tracks.json).
 *
 * Contenu importé comme les autres (slug immuable `{track}--{module}`, archivage logique) : retirer un module
 * d'un parcours archive la liaison sans toucher au module ni à la progression des apprenants.
 */
#[ORM\Entity(repositoryClass: TrackModuleRepository::class)]
#[ORM\UniqueConstraint(columns: ['track_id', 'module_id'])]
#[ORM\Index(columns: ['track_id', 'position'])]
class TrackModule extends AbstractContentEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Track $track;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'module_id', nullable: false, onDelete: 'RESTRICT')]
    private LearningModule $module;

    /** Module d'approfondissement : n'entre pas dans le taux de complétion du parcours. */
    #[ORM\Column]
    private bool $isOptional = false;

    public static function slugFor(string $trackSlug, string $moduleSlug): string
    {
        return $trackSlug . '--' . $moduleSlug;
    }

    public function applyContent(array $fields): void
    {
        $this->track = $fields['@relations']['track'];
        $this->module = $fields['@relations']['module'];
        $this->isOptional = (bool) ($fields['is_optional'] ?? false);
    }

    public function getTrack(): Track
    {
        return $this->track;
    }

    public function getModule(): LearningModule
    {
        return $this->module;
    }

    public function isOptional(): bool
    {
        return $this->isOptional;
    }
}

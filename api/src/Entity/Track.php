<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TrackRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Parcours métier (business-analyst, data-analyst, data-engineer, chef-de-projet), déclaré dans tracks.json.
 *
 * Un parcours n'est qu'un ordonnancement de modules (TrackModule) : un même module (ex. SQL fondamental)
 * est partagé par plusieurs parcours sans duplication de contenu ni de progression.
 */
#[ORM\Entity(repositoryClass: TrackRepository::class)]
#[ORM\Index(name: 'idx_track_fulltext', columns: ['title', 'description'], flags: ['fulltext'])]
class Track extends AbstractContentEntity
{
    #[ORM\Column(length: 180)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $description = '';

    /** Niveau visé (ex. « Débutant → Confirmé »). */
    #[ORM\Column(length: 60)]
    private string $level = '';

    /** Pictogramme du sélecteur de parcours (clé d'icône SVG côté LMS). */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $icon = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $tools = [];

    /** Famille du parcours : « data » (métiers Data & Digital) ou « compta » (diplômes BTS CG, DCG, DSCG). */
    #[ORM\Column(length: 20, options: ['default' => 'data'])]
    private string $category = self::CATEGORY_DATA;

    /**
     * Parcours prérequis (slug) : ce parcours reste verrouillé tant que tous les modules obligatoires du
     * prérequis ne sont pas validés (DCG après le BTS CG, DSCG après le DCG). Levé en mode test administrateur.
     */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $prerequisite = null;

    public const string CATEGORY_DATA = 'data';
    public const string CATEGORY_COMPTA = 'compta';

    public function applyContent(array $fields): void
    {
        $this->title = self::str($fields, 'title');
        $this->description = self::str($fields, 'description');
        $this->level = self::str($fields, 'level');
        $this->icon = self::nullableStr($fields, 'icon');
        $this->tools = array_values(array_map('strval', self::arr($fields, 'tools')));
        $this->category = self::CATEGORY_COMPTA === ($fields['category'] ?? null) ? self::CATEGORY_COMPTA : self::CATEGORY_DATA;
        $this->prerequisite = self::nullableStr($fields, 'prerequisite');
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getPrerequisite(): ?string
    {
        return $this->prerequisite;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getLevel(): string
    {
        return $this->level;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /** @return list<string> */
    public function getTools(): array
    {
        return $this->tools;
    }
}

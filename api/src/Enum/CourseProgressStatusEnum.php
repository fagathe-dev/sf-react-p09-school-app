<?php

declare(strict_types=1);

namespace App\Enum;

/** Faits enregistrés pour un couple apprenant / cours (le verrouillage, lui, est calculé). */
enum CourseProgressStatusEnum: string
{
    case InProgress = 'in_progress';
    /** Échec : verrou de 24 h actif (ou échu, en attente du prochain essai). */
    case Cooldown = 'cooldown';
    /** 3 échecs dans le cycle : relecture du cours et de la fiche exigée avant un nouveau cycle. */
    case DeepReviewRequired = 'deep_review_required';
    case Validated = 'validated';

    public function getLabel(): string
    {
        return match ($this) {
            self::InProgress => 'En cours',
            self::Cooldown => 'Délai entre tentatives',
            self::DeepReviewRequired => 'Révision approfondie requise',
            self::Validated => 'Validé',
        };
    }
}

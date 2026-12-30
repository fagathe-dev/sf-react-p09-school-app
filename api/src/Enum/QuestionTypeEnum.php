<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Types de question gérés par le moteur de quiz. Aucune exécution de code : une question d'audit de code
 * est un QCM / vrai-faux accompagné d'un extrait (`code_snippet`) à lire et analyser.
 *
 * Diplômes comptables : bordereau de saisie (écritures en partie double) et tableau interactif
 * (cellules à compléter : montants, ou réponses à choisir dans une liste).
 */
enum QuestionTypeEnum: string
{
    case Qcm = 'qcm';
    case TrueFalse = 'vrai_faux';
    case Calcul = 'calcul';
    case Bordereau = 'bordereau';
    case Table = 'tableau_interactif';

    /** Autres noms de type acceptés dans les contenus, ramenés au type canonique à l'import. */
    public const array ALIASES = [
        'audit_code' => 'qcm',
        'true_false' => 'vrai_faux',
        'kpi' => 'calcul',
        'bordereau_comptable' => 'bordereau',
        'tableau' => 'tableau_interactif',
    ];

    public static function fromContent(string $type): ?self
    {
        return self::tryFrom(self::ALIASES[$type] ?? $type);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Qcm => 'QCM',
            self::TrueFalse => 'Vrai / Faux',
            self::Calcul => 'Calcul',
            self::Bordereau => 'Bordereau de saisie',
            self::Table => 'Tableau interactif',
        };
    }
}

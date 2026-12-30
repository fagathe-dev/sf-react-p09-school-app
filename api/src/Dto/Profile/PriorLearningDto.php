<?php

declare(strict_types=1);

namespace App\Dto\Profile;

use App\Enum\PriorDiplomaEnum;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Acquis déclarés à l'accueil (ou modifiés dans le profil) : diplôme comptable déjà obtenu et UE dont
 * l'apprenant est dispensé (pré-cochées selon le diplôme, ajustables).
 */
final readonly class PriorLearningDto
{
    /** @param list<string> $exemptedUnits */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [self::class, 'diplomas'], message: 'Diplôme inconnu.')]
        public string $priorDiploma = 'none',
        #[Assert\Count(max: 40)]
        #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 120)])]
        public array $exemptedUnits = [],
    ) {
    }

    /** @return list<string> */
    public static function diplomas(): array
    {
        return array_map(static fn (PriorDiplomaEnum $d): string => $d->value, PriorDiplomaEnum::cases());
    }
}

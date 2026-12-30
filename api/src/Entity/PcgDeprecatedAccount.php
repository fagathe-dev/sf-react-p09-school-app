<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PcgDeprecatedAccountRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Compte supprimé par la réforme ANC 2022-06 et ses comptes de remplacement (diagnostic des bordereaux). */
#[ORM\Entity(repositoryClass: PcgDeprecatedAccountRepository::class)]
class PcgDeprecatedAccount extends AbstractContentEntity
{
    #[ORM\Column(length: 255)]
    private string $oldLabel = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $newCodes = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function applyContent(array $fields): void
    {
        $this->oldLabel = self::str($fields, 'old_label');
        $this->newCodes = array_values(array_map('strval', self::arr($fields, 'new_codes')));
        $this->note = self::nullableStr($fields, 'note');
    }

    public function getOldCode(): string
    {
        return $this->slug;
    }

    public function getOldLabel(): string
    {
        return $this->oldLabel;
    }

    /** @return list<string> */
    public function getNewCodes(): array
    {
        return $this->newCodes;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PcgAccountRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Compte du PCG 2025 (règlement ANC n° 2022-06). Le slug est le numéro de compte. */
#[ORM\Entity(repositoryClass: PcgAccountRepository::class)]
#[ORM\Index(columns: ['class_number'])]
#[ORM\Index(name: 'idx_pcg_account_fulltext', columns: ['code', 'label', 'search_text'], flags: ['fulltext'])]
class PcgAccount extends AbstractContentEntity
{
    #[ORM\Column(length: 10)]
    private string $code = '';

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $parentCode = null;

    #[ORM\Column]
    private int $level = 0;

    #[ORM\Column(length: 255)]
    private string $label = '';

    #[ORM\Column]
    private int $classNumber = 0;

    #[ORM\Column(length: 60)]
    private string $statement = '';

    #[ORM\Column(length: 120)]
    private string $category = '';

    #[ORM\Column(length: 30)]
    private string $normalBalance = '';

    #[ORM\Column]
    private bool $isMandatory = false;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $keywords = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $relatedCodes = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $tip = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $searchText = '';

    public function applyContent(array $fields): void
    {
        $this->code = self::str($fields, 'code');
        $this->parentCode = self::nullableStr($fields, 'parent_code');
        $this->level = (int) ($fields['level'] ?? 0);
        $this->label = mb_substr(self::str($fields, 'label'), 0, 255);
        $this->classNumber = (int) ($fields['class_number'] ?? 0);
        $this->statement = self::str($fields, 'statement');
        $this->category = mb_substr(self::str($fields, 'category'), 0, 120);
        $this->normalBalance = self::str($fields, 'normal_balance');
        $this->isMandatory = (bool) ($fields['is_mandatory'] ?? false);
        $this->keywords = array_values(array_map('strval', self::arr($fields, 'keywords')));
        $this->relatedCodes = array_values(array_map('strval', self::arr($fields, 'related_codes')));
        $this->tip = self::nullableStr($fields, 'tip');
        $this->searchText = self::str($fields, 'search_text');
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getParentCode(): ?string
    {
        return $this->parentCode;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getClassNumber(): int
    {
        return $this->classNumber;
    }

    public function getStatement(): string
    {
        return $this->statement;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getNormalBalance(): string
    {
        return $this->normalBalance;
    }

    public function isMandatory(): bool
    {
        return $this->isMandatory;
    }

    /** @return list<string> */
    public function getKeywords(): array
    {
        return $this->keywords;
    }

    /** @return list<string> */
    public function getRelatedCodes(): array
    {
        return $this->relatedCodes;
    }

    public function getTip(): ?string
    {
        return $this->tip;
    }
}

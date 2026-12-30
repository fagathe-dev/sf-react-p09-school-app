<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PcgDeprecatedAccount;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<PcgDeprecatedAccount>
 */
class PcgDeprecatedAccountRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PcgDeprecatedAccount::class);
    }

    /** @return array<string, list<string>> ancien compte => comptes de remplacement (règlement ANC n° 2022-06) */
    public function findReplacementsByOldCode(): array
    {
        $replacements = [];
        foreach ($this->findBy(['isActive' => true]) as $account) {
            $replacements[$account->getOldCode()] = array_values(array_map('strval', $account->getNewCodes()));
        }

        return $replacements;
    }
}

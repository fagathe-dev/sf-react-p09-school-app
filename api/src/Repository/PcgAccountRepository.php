<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PcgAccount;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<PcgAccount>
 */
class PcgAccountRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PcgAccount::class);
    }

    /** @return list<PcgAccount> */
    public function findActiveOrdered(): array
    {
        return $this->findBy(['isActive' => true], ['position' => 'ASC']);
    }

    /** @return array<string, string> code => intitulé des comptes actifs */
    public function findLabelsByCode(): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('a.code', 'a.label')
            ->where('a.isActive = true')
            ->getQuery()
            ->getArrayResult();
        $labels = [];
        foreach ($rows as $row) {
            $labels[(string) $row['code']] = (string) $row['label'];
        }

        return $labels;
    }
}

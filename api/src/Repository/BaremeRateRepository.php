<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BaremeRate;
use App\Entity\BaremeSet;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<BaremeRate>
 */
class BaremeRateRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BaremeRate::class);
    }

    /** @return list<BaremeRate> */
    public function findActiveBySet(BaremeSet $set): array
    {
        return $this->findBy(['baremeSet' => $set, 'isActive' => true], ['position' => 'ASC']);
    }

    /**
     * Valeurs numériques d'un jeu, alias résolus.
     *
     * @return array<string, float>
     */
    public function findValuesBySet(BaremeSet $set): array
    {
        $rates = $this->findActiveBySet($set);
        $values = [];
        $aliases = [];
        foreach ($rates as $rate) {
            if (null !== $rate->getAliasOf()) {
                $aliases[$rate->getRateKey()] = $rate->getAliasOf();
                continue;
            }
            $values[$rate->getRateKey()] = $rate->getValue();
        }
        foreach ($aliases as $alias => $target) {
            if (isset($values[$target])) {
                $values[$alias] = $values[$target];
            }
        }

        return $values;
    }
}

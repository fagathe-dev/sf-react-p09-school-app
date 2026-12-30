<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LearningModule;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<LearningModule>
 */
class LearningModuleRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LearningModule::class);
    }

    /**
     * UE des diplômes comptables (une UE regroupe plusieurs modules, un par partie), dédoublonnées et triées
     * par diplôme puis numéro.
     *
     * @return list<array{slug: string, code: string, title: string, number: int, diploma: string, moduleCount: int}>
     */
    public function findActiveUnits(): array
    {
        /** @var list<LearningModule> $modules */
        $modules = $this->createQueryBuilder('m')
            ->andWhere('m.isActive = true')
            ->andWhere('m.unit IS NOT NULL')
            ->getQuery()
            ->getResult();

        $units = [];
        foreach ($modules as $module) {
            $unit = $module->getUnit() ?? [];
            $slug = (string) ($unit['slug'] ?? '');
            if ('' === $slug) {
                continue;
            }
            if (isset($units[$slug])) {
                ++$units[$slug]['moduleCount'];
                continue;
            }
            $units[$slug] = [
                'slug' => $slug,
                'code' => (string) ($unit['code'] ?? ''),
                'title' => (string) ($unit['title'] ?? $slug),
                'number' => (int) ($unit['number'] ?? 0),
                'diploma' => (string) ($unit['diploma'] ?? ''),
                'moduleCount' => 1,
            ];
        }
        $units = array_values($units);
        usort($units, static fn (array $a, array $b): int => [$a['diploma'], $a['number'], $a['slug']] <=> [$b['diploma'], $b['number'], $b['slug']]);

        return $units;
    }
}

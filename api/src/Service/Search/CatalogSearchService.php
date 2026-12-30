<?php

declare(strict_types=1);

namespace App\Service\Search;

use App\Entity\Course;
use App\Entity\GlossaryTerm;
use App\Entity\LearningModule;
use App\Entity\MementoBoard;
use App\Entity\Track;
use App\Search\FulltextSearchHelper;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Http\ResponseTrait;

/**
 * Recherche transverse du catalogue (MATCH … AGAINST sur les index FULLTEXT de track, learning_module, course,
 * glossary_term et memento_board ; repli LIKE hors MySQL). Seuls les contenus actifs sont renvoyés.
 */
final readonly class CatalogSearchService
{
    use ResponseTrait;

    public const int LIMIT_PER_TYPE = 8;

    /**
     * Entité => [alias, champs de l'index FULLTEXT (dans l'ordre de l'index), champs des préfixes courts].
     */
    private const array TARGETS = [
        'tracks' => [Track::class, 't', ['t.title', 't.description'], ['t.slug', 't.title']],
        'modules' => [LearningModule::class, 'm', ['m.title', 'm.description'], ['m.code', 'm.title']],
        'courses' => [Course::class, 'c', ['c.code', 'c.title'], ['c.code', 'c.title']],
        'glossary' => [GlossaryTerm::class, 'g', ['g.term', 'g.searchText'], ['g.term']],
        'mementos' => [MementoBoard::class, 'b', ['b.title', 'b.description'], ['b.title']],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private FulltextSearchHelper $fulltext,
    ) {
    }

    public function search(string $query): object
    {
        $results = [];
        foreach (self::TARGETS as $key => [$class, $alias, $fields, $keyFields]) {
            $qb = $this->entityManager->createQueryBuilder()
                ->select($alias)
                ->from($class, $alias)
                ->where(\sprintf('%s.isActive = true', $alias))
                ->setMaxResults(self::LIMIT_PER_TYPE);
            if (!$this->fulltext->apply($qb, $fields, $query, $keyFields, 'q_' . $key)) {
                return $this->sendJson(['query' => $query, 'results' => array_fill_keys(array_keys(self::TARGETS), [])]);
            }
            $results[$key] = array_map(self::view(...), $qb->getQuery()->getResult());
        }

        return $this->sendJson(['query' => $query, 'results' => $results]);
    }

    /** @return array<string, mixed> */
    private static function view(object $entity): array
    {
        return match (true) {
            $entity instanceof Track => ['slug' => $entity->getSlug(), 'title' => $entity->getTitle(), 'level' => $entity->getLevel()],
            $entity instanceof LearningModule => ['slug' => $entity->getSlug(), 'code' => $entity->getCode(), 'title' => $entity->getTitle(), 'domain' => $entity->getDomain()],
            $entity instanceof Course => ['slug' => $entity->getSlug(), 'code' => $entity->getCode(), 'title' => $entity->getTitle(), 'moduleSlug' => $entity->getLearningModule()->getSlug()],
            $entity instanceof GlossaryTerm => ['slug' => $entity->getSlug(), 'term' => $entity->getTerm(), 'simpleDefinition' => $entity->getSimpleDefinition(), 'tags' => $entity->getTags()],
            $entity instanceof MementoBoard => ['slug' => $entity->getSlug(), 'title' => $entity->getTitle(), 'tags' => $entity->getTags()],
            default => [],
        };
    }
}

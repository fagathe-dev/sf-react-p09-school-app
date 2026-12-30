<?php

declare(strict_types=1);

namespace App\Search;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\QueryBuilder;

/**
 * Recherche plein texte sur les index FULLTEXT InnoDB (MySQL 8 / MariaDB 10.11) via MATCH_AGAINST
 * (beberlei/doctrineextensions), en mode booléen avec préfixe : « dupo dcg » → « +dupo* +dcg* ».
 *
 * - Les opérateurs booléens saisis par l'utilisateur (+ - @ > < ( ) ~ * ") sont neutralisés : la
 *   requête est découpée en mots (lettres et chiffres), toujours bindée (aucune concaténation SQL).
 * - InnoDB ignore les mots de moins de 3 caractères (innodb_ft_min_token_size) : ces mots-là
 *   (« P1 », « 51 ») sont cherchés par préfixe LIKE sur les colonnes clés. Une requête uniquement
 *   courte n'utilise que LIKE.
 * - Hors MySQL/MariaDB (SQLite des tests), repli complet sur LIKE « contient ».
 * - Les résultats FULLTEXT sont triés par pertinence (score DESC).
 */
final class FulltextSearchHelper
{
    public const int MIN_TOKEN_LENGTH = 3;
    public const int MAX_TOKENS = 8;

    /**
     * Découpe la saisie en mots de recherche (minuscules, sans opérateurs ni ponctuation).
     *
     * @return list<string>
     */
    public static function tokens(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($query)), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return \array_slice(array_values(array_unique($words)), 0, self::MAX_TOKENS);
    }

    /** Expression booléenne « +mot1* +mot2* » pour les mots indexables (≥ 3 caractères). */
    public static function booleanQuery(string $query): string
    {
        $long = array_filter(self::tokens($query), static fn (string $t): bool => mb_strlen($t) >= self::MIN_TOKEN_LENGTH);

        return implode(' ', array_map(static fn (string $t): string => '+' . $t . '*', $long));
    }

    /**
     * Applique la recherche au QueryBuilder.
     *
     * @param list<string> $fulltextFields champs DQL couverts par l'index FULLTEXT, dans l'ordre de l'index (ex. ['l.firstName', …])
     * @param list<string> $keyFields      champs DQL des recherches par préfixe (mots courts) ; défaut : $fulltextFields
     *
     * @return bool false si la requête ne contient aucun mot (rien n'est appliqué)
     */
    public function apply(QueryBuilder $qb, array $fulltextFields, string $query, array $keyFields = [], string $paramPrefix = 'fts'): bool
    {
        $tokens = self::tokens($query);
        if ([] === $tokens) {
            return false;
        }
        $keyFields = [] === $keyFields ? $fulltextFields : $keyFields;

        if (!$this->supportsFulltext($qb)) {
            // Repli portable (SQLite) : chaque mot doit apparaître dans l'un des champs
            foreach ($tokens as $i => $token) {
                $this->andLike($qb, $fulltextFields, $paramPrefix . '_c' . $i, '%' . $this->escapeLike($token) . '%');
            }

            return true;
        }

        $long = array_values(array_filter($tokens, static fn (string $t): bool => mb_strlen($t) >= self::MIN_TOKEN_LENGTH));
        $short = array_values(array_filter($tokens, static fn (string $t): bool => mb_strlen($t) < self::MIN_TOKEN_LENGTH));

        if ([] !== $long) {
            // Grammaire DQL de beberlei : MATCH_AGAINST(champs…) AGAINST(:param BOOLEAN)
            $match = \sprintf('MATCH_AGAINST(%s) AGAINST(:%s BOOLEAN)', implode(', ', $fulltextFields), $paramPrefix);
            $qb->addSelect($match . ' AS HIDDEN ' . $paramPrefix . '_score')
                ->andWhere($match . ' > 0')
                ->setParameter($paramPrefix, implode(' ', array_map(static fn (string $t): string => '+' . $t . '*', $long)))
                ->addOrderBy($paramPrefix . '_score', 'DESC');
        }

        foreach ($short as $i => $token) {
            $this->andLike($qb, $keyFields, $paramPrefix . '_p' . $i, $this->escapeLike($token) . '%');
        }

        return true;
    }

    public function supportsFulltext(QueryBuilder $qb): bool
    {
        return $qb->getEntityManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }

    /** @param list<string> $fields */
    private function andLike(QueryBuilder $qb, array $fields, string $param, string $pattern): void
    {
        $or = $qb->expr()->orX();
        foreach ($fields as $field) {
            $or->add(\sprintf('LOWER(%s) LIKE :%s', $field, $param));
        }
        $qb->andWhere($or)->setParameter($param, $pattern);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}

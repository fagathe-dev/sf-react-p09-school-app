<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Types\Types;

/**
 * SQLite n'applique pas les longueurs de VARCHAR, MySQL si : on vérifie que le contenu chargé tient
 * dans chaque colonne de longueur fixe, pour que la suite de tests attrape les « Data too long ».
 */
final class ColumnLengthTest extends ApiTestCase
{
    public function testLoadedContentFitsEveryVarcharColumn(): void
    {
        $em = $this->em();
        $connection = $em->getConnection();
        $overflows = [];
        foreach ($em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass) {
                continue;
            }
            foreach ($metadata->fieldMappings as $field => $mapping) {
                if (Types::STRING !== $mapping->type || null === $mapping->length) {
                    continue;
                }
                $column = $metadata->getColumnName($field);
                $table = $connection->quoteSingleIdentifier(trim($metadata->getTableName(), '`'));
                $max = (int) $connection->fetchOne(\sprintf('SELECT MAX(LENGTH(%s)) FROM %s', $column, $table));
                if ($max > $mapping->length) {
                    $overflows[] = \sprintf('%s.%s : %d > %d', $metadata->getTableName(), $column, $max, $mapping->length);
                }
            }
        }
        self::assertSame([], $overflows);
    }
}

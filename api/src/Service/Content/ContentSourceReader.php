<?php

declare(strict_types=1);

namespace App\Service\Content;

use App\Service\Content\ImportReport;

use Symfony\Component\Finder\Finder;

/**
 * Lit le dossier local du contenu (copie du Drive) : tous les *.json, décodés strictement (UTF-8 obligatoire).
 * Le type d'un fichier est déterminé par son contenu, jamais par son nom.
 */
final class ContentSourceReader
{
    /**
     * @return list<array{path: string, sha256: string, data: array<string, mixed>}>
     */
    public function read(string $directory, ImportReport $report): array
    {
        if (!is_dir($directory)) {
            $report->error('SOURCE_NOT_FOUND', \sprintf('Dossier de contenu introuvable : %s', $directory));

            return [];
        }

        $finder = (new Finder())->files()->in($directory)->name('*.json')->sortByName();
        $documents = [];
        foreach ($finder as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $raw = $file->getContents();
            if (!mb_check_encoding($raw, 'UTF-8')) {
                $report->error('FILE_NOT_UTF8', 'Fichier non encodé en UTF-8.', $relative);
                continue;
            }
            try {
                $data = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                $report->error('FILE_INVALID_JSON', 'JSON invalide : ' . $e->getMessage(), $relative);
                continue;
            }
            if (!\is_array($data) || array_is_list($data)) {
                $report->error('FILE_INVALID_ROOT', 'La racine du fichier doit être un objet JSON.', $relative);
                continue;
            }
            /** @var array<string, mixed> $data */
            $documents[] = ['path' => $relative, 'sha256' => hash('sha256', $raw), 'data' => $data];
        }

        return $documents;
    }
}

<?php

declare(strict_types=1);

namespace App\Service\Upload;

use App\Exception\ApiException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Stockage des fichiers téléversés (avatars…) dans le dossier `uploads/` à la racine de l'API,
 * exposé par le lien symbolique `public/uploads` → `../uploads` (commande app:uploads:link).
 *
 * En base, on ne conserve que le chemin relatif (ex. `avatars/0193….webp`) ; l'API rend toujours
 * l'URL absolue `{UPLOADS_BASE_URL}/uploads/{chemin}`. Les noms sont générés (UUID v7) : jamais le nom
 * fourni par le client, et l'extension vient du type MIME détecté sur le contenu.
 */
final readonly class UploadStorage
{
    public const string PUBLIC_PREFIX = 'uploads';

    private Filesystem $filesystem;

    public function __construct(
        #[Autowire('%env(resolve:UPLOADS_DIR)%')]
        private string $uploadsDir,
        #[Autowire(env: 'UPLOADS_BASE_URL')]
        private string $baseUrl,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @param list<string> $allowedMimeTypes
     *
     * @return string chemin relatif au dossier uploads/ (à stocker en base)
     */
    public function store(UploadedFile $file, string $directory, array $allowedMimeTypes, int $maxBytes): string
    {
        if (!$file->isValid()) {
            throw new ApiException('Le fichier n\'a pas pu être reçu.', Response::HTTP_BAD_REQUEST, 'upload_failed');
        }
        if ($file->getSize() > $maxBytes) {
            throw new ApiException(\sprintf('Fichier trop volumineux (%d Mo maximum).', intdiv($maxBytes, 1024 * 1024)), Response::HTTP_UNPROCESSABLE_ENTITY, 'file_too_large');
        }
        // Type MIME détecté sur le contenu (finfo), pas celui déclaré par le client
        $mime = (string) $file->getMimeType();
        if (!\in_array($mime, $allowedMimeTypes, true)) {
            throw new ApiException('Format de fichier non accepté.', Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid_file_type');
        }

        $directory = $this->safeRelative($directory);
        $name = Uuid::v7()->toRfc4122() . '.' . ($file->guessExtension() ?? 'bin');
        $file->move($this->uploadsDir . '/' . $directory, $name);

        return $directory . '/' . $name;
    }

    public function delete(?string $relativePath): void
    {
        if (null === $relativePath || '' === $relativePath) {
            return;
        }
        $this->filesystem->remove($this->absolutePath($relativePath));
    }

    /** URL absolue publique d'un fichier, ou null s'il n'y en a pas. */
    public function url(?string $relativePath): ?string
    {
        if (null === $relativePath || '' === $relativePath) {
            return null;
        }
        $segments = array_map(rawurlencode(...), explode('/', $this->safeRelative($relativePath)));

        return \sprintf('%s/%s/%s', rtrim($this->baseUrl, '/'), self::PUBLIC_PREFIX, implode('/', $segments));
    }

    public function absolutePath(string $relativePath): string
    {
        return $this->uploadsDir . '/' . $this->safeRelative($relativePath);
    }

    public function uploadsDir(): string
    {
        return $this->uploadsDir;
    }

    /** Refuse toute sortie du dossier uploads/ (.., chemin absolu, caractères de contrôle). */
    private function safeRelative(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ('' === $path || 1 === preg_match('#(^|/)\.\.?(/|$)|[\x00-\x1F\x7F]|:#', $path)) {
            throw new \InvalidArgumentException(\sprintf('Chemin de fichier invalide : "%s".', $path));
        }

        return $path;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\Upload\UploadStorage;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Téléversements : stockage dans UPLOADS_DIR, rendu en URL absolue {UPLOADS_BASE_URL}/uploads/…. */
final class UploadTest extends ApiTestCase
{
    /** PNG 1×1 transparent. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function testAvatarIsStoredAndServedWithAnAbsoluteUrl(): void
    {
        $token = $this->loginAs($this->createLearner());
        $storage = static::getContainer()->get(UploadStorage::class);

        $profile = $this->upload($token, $this->tmpFile(base64_decode(self::PNG), 'photo.png'));
        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('#^https://api\.example\.test/uploads/avatars/[0-9a-f-]{36}\.png$#', (string) $profile['avatarUrl']);
        $first = substr((string) $profile['avatarUrl'], \strlen('https://api.example.test/uploads/'));
        self::assertFileExists($storage->absolutePath($first));

        // Le profil et la session renvoient la même URL absolue
        self::assertSame($profile['avatarUrl'], $this->request('GET', '/api/profile', token: $token)['avatarUrl']);

        // Remplacement : l'ancien fichier est supprimé
        $second = $this->upload($token, $this->tmpFile(base64_decode(self::PNG), 'autre.png'));
        self::assertNotSame($profile['avatarUrl'], $second['avatarUrl']);
        self::assertFileDoesNotExist($storage->absolutePath($first));

        $deleted = $this->request('DELETE', '/api/profile/avatar', token: $token);
        self::assertResponseIsSuccessful();
        self::assertNull($deleted['avatarUrl']);
    }

    public function testSvgAndFakeImagesAreRejected(): void
    {
        $token = $this->loginAs($this->createLearner());
        $svg = $this->upload($token, $this->tmpFile('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'avatar.svg'));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_file_type', $svg['code']);

        // Extension trompeuse : le type est détecté sur le contenu
        $this->upload($token, $this->tmpFile('<?php echo 1;', 'avatar.png'));
        self::assertResponseStatusCodeSame(422);
    }

    public function testAvatarUploadRequiresAuthentication(): void
    {
        $this->client->request('POST', '/api/profile/avatar', files: ['avatar' => $this->tmpFile(base64_decode(self::PNG), 'a.png')]);
        self::assertResponseStatusCodeSame(401);
    }

    /** @return array<string, mixed> */
    private function upload(string $token, UploadedFile $file): array
    {
        $this->client->request('POST', '/api/profile/avatar', files: ['avatar' => $file], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'HTTP_ACCEPT' => 'application/json']);

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function tmpFile(string $content, string $clientName): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cc-upload-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $clientName, null, null, true);
    }
}

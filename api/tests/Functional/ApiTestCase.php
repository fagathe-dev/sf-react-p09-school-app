<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Base des tests HTTP : base SQLite construite une fois par exécution (schéma + fixtures complètes,
 * c'est-à-dire tout le contenu réel de CONTENT_SOURCE_DIR et les deux comptes).
 * Chaque test crée ses propres apprenants pour rester indépendant des autres.
 */
abstract class ApiTestCase extends WebTestCase
{
    private static bool $databaseReady = false;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        if (!self::$databaseReady) {
            $em = $this->em();
            $tool = new SchemaTool($em);
            $metadata = $em->getMetadataFactory()->getAllMetadata();
            $tool->dropDatabase();
            $tool->createSchema($metadata);

            $application = new Application(self::$kernel);
            $application->setAutoExit(false);
            $output = new BufferedOutput();
            $code = $application->run(new ArrayInput(['command' => 'doctrine:fixtures:load', '--no-interaction' => true]), $output);
            self::assertSame(0, $code, $output->fetch());
            self::$databaseReady = true;
        }
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function createLearner(string $password = 'Mot-de-passe-test-1'): User
    {
        $user = (new User('test-' . bin2hex(random_bytes(5)) . '@example.test'))->setDisplayName('Apprenant de test');
        $user->setIsVerified(true);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    protected function loginAs(User $user, string $password = 'Mot-de-passe-test-1'): string
    {
        $data = $this->request('POST', '/api/login', ['email' => $user->getEmail(), 'password' => $password]);
        self::assertResponseIsSuccessful();

        return (string) $data['token'];
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers en-têtes HTTP supplémentaires (ex. ['X-Test-Mode' => '1'])
     *
     * @return array<string, mixed>
     */
    protected function request(string $method, string $uri, ?array $body = null, ?string $token = null, array $headers = []): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $this->client->request($method, $uri, server: $server, content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
        $content = (string) $this->client->getResponse()->getContent();

        return '' === $content ? [] : (array) json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
    }

    protected function rawResponse(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }
}

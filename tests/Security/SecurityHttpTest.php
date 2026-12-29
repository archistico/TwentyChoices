<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Shared\Time\SystemClock;
use App\Tests\Support\FrozenClock;
use App\Tests\Support\TransactionalWebTestCase;
use DateTimeImmutable;

final class SecurityHttpTest extends TransactionalWebTestCase
{
    public function testSecurityHeadersUseStrictExternalStylePolicy(): void
    {
        $client = $this->createTransactionalClient();
        $client->request('GET', '/');
        $response = $client->getResponse();

        self::assertTrue($response->isSuccessful());
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $csp = (string) $response->headers->get('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self'", $csp);
        self::assertStringContainsString("style-src 'self'", $csp);
        self::assertStringNotContainsString("'unsafe-inline'", $csp);
        self::assertNotSame('', (string) $response->headers->get('X-Request-Id'));

        $client->request('GET', '/health');
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $client->request('GET', '/ready');
        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testAdminAreaRequiresAuthenticationEvenFromAllowedIp(): void
    {
        $client = $this->createTransactionalClient();
        $client->request('GET', '/admin/diagnostica');

        self::assertTrue($client->getResponse()->isRedirect('/admin/login'));
    }

    public function testAdminAreaRejectsNonAllowedRemoteAddressBeforeLogin(): void
    {
        $client = $this->createTransactionalClient();
        $client->request('GET', '/admin/login', [], [], ['REMOTE_ADDR' => '203.0.113.10']);

        self::assertSame(403, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertStringNotContainsString('203.0.113.10', (string) $client->getResponse()->getContent());
    }

    /** @dataProvider encodedAdminPaths */
    public function testEncodedAdminRouteRequiresAuthentication(string $path): void
    {
        $client = $this->createTransactionalClient();
        $client->request('GET', $path);

        self::assertTrue($client->getResponse()->isRedirect('/admin/login'));
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    /** @dataProvider encodedAdminPaths */
    public function testEncodedAdminRouteRejectsDisallowedNetwork(string $path): void
    {
        $client = $this->createTransactionalClient();
        $client->request('GET', $path, [], [], ['REMOTE_ADDR' => '203.0.113.10']);

        self::assertSame(403, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    /** @return iterable<string, array{string}> */
    public static function encodedAdminPaths(): iterable
    {
        yield 'encoded first letter' => ['/%61dmin/diagnostica'];
        yield 'encoded separator' => ['/admin%2Fdiagnostica'];
        yield 'encoded prefix and separator' => ['/%61dmin%2fdiagnostica'];
    }

    public function testNotFoundPageIsGeneric(): void
    {
        $client = $this->createTransactionalClient();
        $client->request('GET', '/pagina-che-non-esiste');
        self::assertSame(404, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Pagina non trovata', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('No route found', (string) $client->getResponse()->getContent());
    }

    public function testRepeatedHomeRequestsCannotCreateUnlimitedAnonymousSessions(): void
    {
        $client = $this->createTransactionalClient();
        self::getContainer()->set(SystemClock::class, new FrozenClock(new DateTimeImmutable('2035-01-01 12:00:00 UTC')));
        $connection = $this->testConnection();
        $before = (int) $connection->fetchOne('SELECT COUNT(*) FROM player_session');

        for ($attempt = 0; $attempt < 60; ++$attempt) {
            $client->getCookieJar()->clear();
            $client->request('GET', '/', [], [], ['REMOTE_ADDR' => '203.0.113.50']);
            self::assertResponseIsSuccessful();
        }

        $beforeBlockedRequest = (int) $connection->fetchOne('SELECT COUNT(*) FROM audit_event');
        $client->getCookieJar()->clear();
        $client->request('GET', '/', [], [], ['REMOTE_ADDR' => '203.0.113.50']);

        self::assertSame(429, $client->getResponse()->getStatusCode());
        self::assertSame('60', $client->getResponse()->headers->get('Retry-After'));
        self::assertSame($before + 60, (int) $connection->fetchOne('SELECT COUNT(*) FROM player_session'));
        self::assertSame($beforeBlockedRequest, (int) $connection->fetchOne('SELECT COUNT(*) FROM audit_event'));
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    public function testHealthEndpointReturnsServiceStatus(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'application/json',
            (string) $client->getResponse()->headers->get('content-type'),
        );

        /** @var array<string, string> $payload */
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('ok', $payload['status']);
        self::assertSame('bank-loan-api', $payload['service']);
        self::assertSame('test', $payload['environment']);
        self::assertArrayHasKey('timestamp', $payload);
    }

    public function testOpenApiDocumentIsAvailable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/doc.json');

        self::assertResponseIsSuccessful();

        /** @var array{paths?: array<string, mixed>} $document */
        $document = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('/api/health', $document['paths'] ?? []);
    }
}

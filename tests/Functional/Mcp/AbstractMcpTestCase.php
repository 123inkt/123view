<?php

declare(strict_types=1);

namespace DR\Review\Tests\Functional\Mcp;

use DR\Review\Tests\AbstractFunctionalTestCase;
use DR\Review\Tests\DataFixtures\Test\UserAccessTokenFixtures;
use Nette\Utils\Json;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

abstract class AbstractMcpTestCase extends AbstractFunctionalTestCase
{
    protected const PROTOCOL_VERSION = '2024-11-05';
    protected const SERVER_HEADERS   = [
        'CONTENT_TYPE'       => 'application/json',
        'HTTP_ACCEPT'        => 'application/json, text/event-stream',
        'HTTP_AUTHORIZATION' => 'Bearer ' . UserAccessTokenFixtures::TOKEN_VALUE,
    ];

    /**
     * @throws Throwable
     */
    protected function initializeMcp(): string
    {
        $this->client->request(
            Request::METHOD_POST,
            '/_mcp',
            server : self::SERVER_HEADERS,
            content: Json::encode([
                'jsonrpc' => '2.0',
                'id'      => 1,
                'method'  => 'initialize',
                'params'  => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'capabilities'    => (object)[],
                    'clientInfo'      => ['name' => 'test-client', 'version' => '1.0'],
                ],
            ]),
        );

        static::assertResponseIsSuccessful();
        $sessionId = $this->client->getResponse()->headers->get('Mcp-Session-Id');
        static::assertNotEmpty($sessionId);

        return $sessionId;
    }

    /**
     * @throws Throwable
     */
    protected function createMcpSession(): string
    {
        // Keep the access token fixture in the same transaction across requests.
        $this->client->disableReboot();
        $sessionId = $this->initializeMcp();
        $this->client->request(
            Request::METHOD_POST,
            '/_mcp',
            server : array_merge(self::SERVER_HEADERS, ['HTTP_MCP_SESSION_ID' => $sessionId]),
            content: Json::encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']),
        );
        static::assertResponseIsSuccessful();

        return $sessionId;
    }
}

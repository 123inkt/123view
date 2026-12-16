<?php

declare(strict_types=1);

namespace DR\Review\Tests\Functional\Mcp;

use DR\Review\Tests\AbstractFunctionalTestCase;
use DR\Review\Tests\DataFixtures\Test\UserAccessTokenFixtures;
use Mcp\Server\Session\Session;
use Mcp\Server\Session\SessionStoreInterface;
use Nette\Utils\Json;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Uid\Uuid;
use Throwable;

#[CoversNothing]
class McpServerTest extends AbstractFunctionalTestCase
{
    private const PROTOCOL_VERSION = '2024-11-05';
    private const SERVER_HEADERS   = [
        'CONTENT_TYPE'      => 'application/json',
        'HTTP_ACCEPT'       => 'application/json, text/event-stream',
        'HTTP_AUTHORIZATION' => 'Bearer ' . UserAccessTokenFixtures::TOKEN_VALUE,
    ];

    /**
     * @throws Throwable
     */
    public function testUnauthenticated(): void
    {
        $this->client->request(
            Request::METHOD_POST,
            '/_mcp',
            server : [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT'  => 'application/json, text/event-stream',
            ],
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

        static::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    /**
     * @throws Throwable
     */
    public function testInitialize(): void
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

        $data = $this->getResponseArray();
        static::assertSame('2.0', $data['jsonrpc']);
        static::assertArrayHasKey('result', $data);
        static::assertIsArray($data['result']);
        static::assertIsString($data['result']['protocolVersion']);
        static::assertNotEmpty($this->client->getResponse()->headers->get('Mcp-Session-Id'));
    }

    /**
     * @throws Throwable
     */
    public function testToolsList(): void
    {
        $sessionId = $this->createMcpSession();

        $this->client->request(
            Request::METHOD_POST,
            '/_mcp',
            server : array_merge(self::SERVER_HEADERS, ['HTTP_MCP_SESSION_ID' => $sessionId]),
            content: Json::encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']),
        );

        static::assertResponseStatusCodeSame(Response::HTTP_OK);

        $data = $this->getResponseArray();
        static::assertSame('2.0', $data['jsonrpc']);
        static::assertArrayHasKey('result', $data);
        static::assertIsArray($data['result']);
        static::assertIsArray($data['result']['tools']);

        $toolNames = array_column($data['result']['tools'], 'name');
        static::assertCount(18, $toolNames);
        static::assertContains('get_code_review', $toolNames);
        static::assertContains('get_code_reviews', $toolNames);
        static::assertContains('get_code_review_diff', $toolNames);
        static::assertContains('get_code_review_comments', $toolNames);
        static::assertContains('get_comment_replies', $toolNames);
        static::assertContains('get_current_user', $toolNames);
        static::assertContains('add_comment', $toolNames);
        static::assertContains('add_comment_reply', $toolNames);
        static::assertContains('update_comment', $toolNames);
        static::assertContains('update_comment_reply', $toolNames);
        static::assertContains('delete_comment', $toolNames);
        static::assertContains('delete_comment_reply', $toolNames);
        static::assertContains('read_file', $toolNames);
        static::assertContains('list_files', $toolNames);
        static::assertContains('get_review_id_from_url', $toolNames);
        static::assertContains('accept_review', $toolNames);
        static::assertContains('reject_review', $toolNames);
        static::assertContains('resolve_comment', $toolNames);
    }

    /**
     * @throws Throwable
     */
    public function testCallCurrentUser(): void
    {
        $sessionId = $this->createMcpSession();

        $this->client->request(
            Request::METHOD_POST,
            '/_mcp',
            server : array_merge(self::SERVER_HEADERS, ['HTTP_MCP_SESSION_ID' => $sessionId]),
            content: Json::encode([
                'jsonrpc' => '2.0',
                'id'      => 2,
                'method'  => 'tools/call',
                'params'  => ['name' => 'get_current_user', 'arguments' => (object)[]],
            ]),
        );

        static::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = $this->getResponseArray();
        static::assertArrayNotHasKey('error', $data);
        static::assertIsArray($data['result']);
        static::assertFalse($data['result']['isError'] ?? false);
        static::assertStringContainsString('Sherlock Holmes', Json::encode($data['result']));
    }

    /**
     * @throws Throwable
     */
    public function testSubscriptionsListen(): void
    {
        $request = Request::create(
            '/_mcp',
            Request::METHOD_POST,
            server: array_merge(self::SERVER_HEADERS, [
                'HTTP_MCP_PROTOCOL_VERSION' => '2026-07-28',
                'HTTP_MCP_METHOD'           => 'subscriptions/listen',
            ]),
            content: Json::encode([
                'jsonrpc' => '2.0',
                'id'      => 1,
                'method'  => 'subscriptions/listen',
                'params'  => [
                    '_meta' => [
                        'io.modelcontextprotocol/protocolVersion'    => '2026-07-28',
                        'io.modelcontextprotocol/clientCapabilities' => (object)[],
                    ],
                ],
            ])
        );

        // Inspect the response without consuming the long-lived subscription stream.
        $response = $this->client->getKernel()->handle($request);

        static::assertInstanceOf(StreamedResponse::class, $response);
        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame('text/event-stream; charset=UTF-8', $response->headers->get('Content-Type'));
        static::assertSame('no', $response->headers->get('X-Accel-Buffering'));
        static::assertNotNull($response->getCallback());
    }

    /**
     * @return list<class-string>
     */
    protected function getFixtures(): array
    {
        return [UserAccessTokenFixtures::class];
    }

    /**
     * Create an initialized MCP session directly via the session store service,
     * bypassing the HTTP handshake entirely.
     */
    private function createMcpSession(): string
    {
        $store   = static::getService(SessionStoreInterface::class, 'mcp.server.default.session.store');

        $session = new Session($store, Uuid::v4());
        $session->set('initialized', true);
        $session->set('client_info', ['name' => 'test-client', 'version' => '1.0']);
        $session->set('client_capabilities', []);
        $session->save();

        return $session->getId()->toRfc4122();
    }
}

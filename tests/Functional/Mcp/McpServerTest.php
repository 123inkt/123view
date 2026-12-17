<?php

declare(strict_types=1);

namespace DR\Review\Tests\Functional\Mcp;

use DR\Review\Tests\DataFixtures\Test\UserAccessTokenFixtures;
use Nette\Utils\Json;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

#[CoversNothing]
class McpServerTest extends AbstractMcpTestCase
{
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
        $this->initializeMcp();

        $data = $this->getResponseArray();
        static::assertSame('2.0', $data['jsonrpc']);
        static::assertArrayHasKey('result', $data);
        static::assertIsArray($data['result']);
        static::assertIsString($data['result']['protocolVersion']);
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
}

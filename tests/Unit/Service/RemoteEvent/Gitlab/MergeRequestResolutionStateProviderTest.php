<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Service\RemoteEvent\Gitlab;

use DR\Review\Entity\Review\CommentStateEnum;
use DR\Review\Model\Api\Gitlab\Discussion;
use DR\Review\Model\Api\Gitlab\Note;
use DR\Review\Service\Api\Gitlab\Discussions;
use DR\Review\Service\RemoteEvent\Gitlab\MergeRequestResolutionStateProvider;
use DR\Review\Tests\AbstractTestCase;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

#[CoversClass(MergeRequestResolutionStateProvider::class)]
class MergeRequestResolutionStateProviderTest extends AbstractTestCase
{
    private Discussions&MockObject              $discussions;
    private MergeRequestResolutionStateProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->discussions = $this->createMock(Discussions::class);
        $this->provider    = new MergeRequestResolutionStateProvider($this->discussions);
    }

    /**
     * @throws Throwable
     */
    public function testGetResolutionStates(): void
    {
        $this->expectDebugMessages([
            'fetching discussion resolution states',
            'found note resolution state',
            'found note resolution state',
            'skipping non-resolvable note',
            'skipping note without resolution state',
            'discussion resolution states fetched',
        ]);
        $this->discussions->expects($this->once())->method('getDiscussions')->with(123, 7)->willReturnCallback(function (): Generator {
            yield $this->createDiscussion(42, true);
            yield $this->createDiscussion(43, false);
            yield $this->createDiscussion(44, true, false);
            yield $this->createDiscussion(45, null);
        });

        static::assertSame([
            '7:discussion:42' => CommentStateEnum::Resolved,
            '7:discussion:43' => CommentStateEnum::Open,
        ], $this->provider->getResolutionStates(123, 7));
    }

    /**
     * @throws Throwable
     */
    public function testNoDiscussions(): void
    {
        $this->expectDebugMessages(['fetching discussion resolution states', 'discussion resolution states fetched']);
        $this->discussions->expects($this->once())->method('getDiscussions')->with(123, 7)->willReturnCallback(static function (): Generator {
            yield from [];
        });

        static::assertSame([], $this->provider->getResolutionStates(123, 7));
    }

    /**
     * @throws Throwable
     */
    public function testLaterPageFailurePropagates(): void
    {
        $this->expectDebugMessages(['fetching discussion resolution states', 'found note resolution state']);
        $failure = new RuntimeException('next page failed');
        $this->discussions->expects($this->once())->method('getDiscussions')->with(123, 7)->willReturnCallback(function () use ($failure): Generator {
            yield $this->createDiscussion(42, true);
            throw $failure;
        });

        $this->expectExceptionObject($failure);

        $this->provider->getResolutionStates(123, 7);
    }

    /**
     * @param string[] $messages
     */
    private function expectDebugMessages(array $messages): void
    {
        $logger     = $this->createMock(LoggerInterface::class);
        $invocation = $this->exactly(count($messages));
        $logger->expects($invocation)->method('debug')->willReturnCallback(
            static function (string $message, array $context) use ($messages, $invocation): void {
                static::assertSame('MergeRequestResolutionStateProvider: ' . $messages[$invocation->numberOfInvocations() - 1], $message);
                static::assertSame(123, $context['projectId']);
                static::assertSame(7, $context['mergeRequestIId']);
                if (str_contains($message, 'note')) {
                    static::assertArrayHasKey('referenceId', $context);
                }
                if (str_contains($message, 'found note resolution state')) {
                    static::assertContains($context['state'], ['open', 'resolved']);
                }
                if (str_contains($message, 'states fetched')) {
                    static::assertArrayHasKey('count', $context);
                }
            }
        );
        $this->provider->setLogger($logger);
    }

    private function createDiscussion(int $id, ?bool $resolved, bool $resolvable = true): Discussion
    {
        $note             = new Note();
        $note->id         = $id;
        $note->resolvable = $resolvable;
        $note->resolved   = $resolved;
        $discussion       = new Discussion();
        $discussion->id   = 'discussion';
        $discussion->addNote($note);

        return $discussion;
    }
}

<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Service\RemoteEvent\Gitlab;

use DR\Review\Doctrine\Type\CodeReviewStateType;
use DR\Review\Entity\Repository\Repository;
use DR\Review\Entity\Review\CodeReview;
use DR\Review\Entity\Review\Comment;
use DR\Review\Entity\Review\CommentModificationEnum;
use DR\Review\Entity\Review\CommentStateEnum;
use DR\Review\Model\Api\Gitlab\Discussion;
use DR\Review\Model\Api\Gitlab\Note;
use DR\Review\Model\Api\Gitlab\Project;
use DR\Review\Model\Webhook\Gitlab\MergeRequestEvent;
use DR\Review\Model\Webhook\Gitlab\PushEvent;
use DR\Review\Repository\Config\RepositoryRepository;
use DR\Review\Repository\Review\CommentRepository;
use DR\Review\Service\Api\Gitlab\Discussions;
use DR\Review\Service\RemoteEvent\Gitlab\UpdatedMergeRequestEventHandler;
use DR\Review\Tests\AbstractTestCase;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

#[CoversClass(UpdatedMergeRequestEventHandler::class)]
class UpdatedMergeRequestEventHandlerTest extends AbstractTestCase
{
    private RepositoryRepository&MockObject $repositoryRepository;
    private CommentRepository&MockObject    $commentRepository;
    private Discussions&MockObject          $discussions;
    private UpdatedMergeRequestEventHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repositoryRepository = $this->createMock(RepositoryRepository::class);
        $this->commentRepository    = $this->createMock(CommentRepository::class);
        $this->discussions          = $this->createMock(Discussions::class);
        $this->handler              = new UpdatedMergeRequestEventHandler(
            $this->repositoryRepository,
            $this->commentRepository,
            $this->discussions,
        );
    }

    public function testSupportsOnlyMergeRequestUpdates(): void
    {
        $this->repositoryRepository->expects($this->never())->method(static::anything());
        $this->commentRepository->expects($this->never())->method(static::anything());
        $this->discussions->expects($this->never())->method(static::anything());

        $event = $this->createEvent();
        static::assertTrue($this->handler->supports($event));
        $event->action = 'approved';
        static::assertFalse($this->handler->supports($event));
        static::assertFalse($this->handler->supports(new PushEvent()));
    }

    /**
     * @throws Throwable
     */
    public function testUnknownRepository(): void
    {
        $this->expectDebug('UpdatedMergeRequestEventHandler: skipping unknown or inactive repository');
        $this->repositoryRepository->expects($this->once())->method('findByProperty')->with('gitlab-project-id', '123')->willReturn(null);
        $this->commentRepository->expects($this->never())->method(static::anything());
        $this->discussions->expects($this->never())->method(static::anything());

        $this->handler->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testInactiveRepository(): void
    {
        $this->expectDebug('UpdatedMergeRequestEventHandler: skipping unknown or inactive repository');
        $this->repositoryRepository->expects($this->once())->method('findByProperty')->willReturn(new Repository()->setActive(false));
        $this->commentRepository->expects($this->never())->method(static::anything());
        $this->discussions->expects($this->never())->method(static::anything());

        $this->handler->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testNoLinkedCommentsStillCallsApi(): void
    {
        $this->expectDebug('UpdatedMergeRequestEventHandler: comments updated', ['updatedCount' => 0]);
        $this->expectComments([]);
        $this->discussions->expects($this->once())->method('getDiscussions')->with(123, 7)->willReturnCallback(function (): Generator {
            yield $this->createDiscussion(42, true);
        });
        $this->commentRepository->expects($this->never())->method('save');

        $this->handler->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testNoResolutionStatesSkipsCommentLookup(): void
    {
        $this->expectDebug('UpdatedMergeRequestEventHandler: no discussion resolution states found');
        $this->repositoryRepository->expects($this->once())->method('findByProperty')->willReturn(new Repository()->setActive(true));
        $this->discussions->expects($this->once())->method('getDiscussions')->with(123, 7)->willReturnCallback(function (): Generator {
            yield $this->createDiscussion(42, true, false);
            yield $this->createDiscussion(43, null);
        });
        $this->commentRepository->expects($this->never())->method(static::anything());

        $this->handler->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testReconcilesAndDeduplicates(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('debug')
            ->with('UpdatedMergeRequestEventHandler: comments updated', self::callback(
                static function (array $context): bool {
                    static $call = 0;

                    static::assertSame(['projectId' => 123, 'mergeRequestIId' => 7, 'updatedCount' => $call === 0 ? 2 : 0], $context);
                    ++$call;

                    return true;
                }
            ));
        $this->handler->setLogger($logger);
        $openReview   = new CodeReview()->setState(CodeReviewStateType::OPEN);
        $closedReview = new CodeReview()->setState(CodeReviewStateType::CLOSED);
        $resolve      = new Comment()->setExtReferenceId('7:discussion:42')->setMessage('local text')->setReview($closedReview);
        $reopen       = new Comment()->setExtReferenceId('7:discussion:43')->setState(CommentStateEnum::Resolved)->setReview($openReview);
        $comments     = [$resolve, $reopen];
        $this->expectComments($comments, 2, ['7:discussion:42', '7:discussion:43']);
        $this->discussions->expects($this->exactly(2))->method('getDiscussions')->with(123, 7)->willReturnCallback(function (): Generator {
            yield $this->createDiscussion(42, true);
            yield $this->createDiscussion(43, false);
        });
        $this->commentRepository->expects($this->exactly(2))->method('save')->willReturnCallback(
            static function (Comment $comment, bool $flush) use ($comments): void {
                static::assertContains($comment, $comments);
                static::assertTrue($flush);
                static::assertSame(CommentModificationEnum::Gitlab, $comment->getModifiedBy());
            }
        );

        $this->handler->handle($this->createEvent());
        $this->handler->handle($this->createEvent());

        static::assertSame(CommentStateEnum::Resolved, $resolve->getState());
        static::assertSame(CommentStateEnum::Open, $reopen->getState());
        static::assertSame('local text', $resolve->getMessage());
        static::assertSame(CodeReviewStateType::CLOSED, $closedReview->getState());
        static::assertSame(CodeReviewStateType::OPEN, $openReview->getState());
    }

    /**
     * @throws Throwable
     */
    public function testIgnoresUnmatchedNotes(): void
    {
        $references = ['7:discussion:42', '7:discussion:43', '7:discussion:44', '7:other:45', '8:discussion:45'];
        $comments   = array_map(static fn(string $reference) => new Comment()->setExtReferenceId($reference), $references);
        $this->expectComments($comments, 1, ['7:discussion:45']);
        $this->discussions->expects($this->once())->method('getDiscussions')->willReturnCallback(function (): Generator {
            yield $this->createDiscussion(43, true, false);
            yield $this->createDiscussion(44, null);
            yield $this->createDiscussion(45, true);
        });
        $this->commentRepository->expects($this->never())->method('save');

        $this->handler->handle($this->createEvent());

        foreach ($comments as $comment) {
            static::assertSame(CommentStateEnum::Open, $comment->getState());
            static::assertSame(CommentModificationEnum::Local, $comment->getModifiedBy());
        }
    }

    /**
     * @throws Throwable
     */
    public function testLaterPageFailureIsAtomic(): void
    {
        $comment = new Comment()->setExtReferenceId('7:discussion:42');
        $this->repositoryRepository->expects($this->once())->method('findByProperty')->willReturn(new Repository()->setActive(true));
        $this->commentRepository->expects($this->never())->method(static::anything());
        $failure = new RuntimeException('next page failed');
        $this->discussions->expects($this->once())->method('getDiscussions')->willReturnCallback(function () use ($failure): Generator {
            yield $this->createDiscussion(42, true);
            throw $failure;
        });
        try {
            $this->handler->handle($this->createEvent());
            static::fail('Expected the API failure to propagate');
        } catch (RuntimeException $exception) {
            static::assertSame($failure, $exception);
        }
        static::assertSame(CommentStateEnum::Open, $comment->getState());
        static::assertSame(CommentModificationEnum::Local, $comment->getModifiedBy());
    }

    /**
     * @param Comment[] $comments
     * @param string[]  $references
     */
    private function expectComments(array $comments, int $calls = 1, array $references = ['7:discussion:42']): void
    {
        $repository = new Repository()->setActive(true);
        $this->repositoryRepository->expects($this->exactly($calls))->method('findByProperty')
            ->with('gitlab-project-id', '123')->willReturn($repository);
        $this->commentRepository->expects($this->exactly($calls))->method('findBy')
            ->with(['extReferenceId' => $references])->willReturn($comments);
    }

    /**
     * @param array<string, int> $context
     */
    private function expectDebug(string $message, array $context = []): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with($message, ['projectId' => 123, 'mergeRequestIId' => 7] + $context);
        $this->handler->setLogger($logger);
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

    private function createEvent(): MergeRequestEvent
    {
        $event              = new MergeRequestEvent();
        $event->project     = new Project();
        $event->project->id = 123;
        $event->iid         = 7;
        $event->action      = 'update';

        return $event;
    }
}

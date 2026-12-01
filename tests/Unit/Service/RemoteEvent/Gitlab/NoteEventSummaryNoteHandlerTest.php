<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Service\RemoteEvent\Gitlab;

use DR\Review\Controller\App\Review\ReviewController;
use DR\Review\Doctrine\Type\CodeReviewStateType;
use DR\Review\Entity\Repository\Repository;
use DR\Review\Entity\Review\CodeReview;
use DR\Review\Message\SummaryNote\SummaryNoteCreated;
use DR\Review\Message\SummaryNote\SummaryNoteUpdated;
use DR\Review\Model\Api\Gitlab\MergeRequest;
use DR\Review\Model\Api\Gitlab\Position;
use DR\Review\Model\Api\Gitlab\User;
use DR\Review\Model\Mercure\UpdateMessage;
use DR\Review\Model\Webhook\Gitlab\NoteEvent;
use DR\Review\Model\Webhook\Gitlab\PushEvent;
use DR\Review\Repository\Config\RepositoryRepository;
use DR\Review\Repository\Review\CodeReviewRepository;
use DR\Review\Service\Mercure\MessagePublisher;
use DR\Review\Service\RemoteEvent\Gitlab\NoteEventSummaryNoteHandler;
use DR\Review\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;
use function DR\PHPUnitExtensions\Mock\consecutive;

#[CoversClass(NoteEventSummaryNoteHandler::class)]
class NoteEventSummaryNoteHandlerTest extends AbstractTestCase
{
    private RepositoryRepository&MockObject  $repositoryRepository;
    private CodeReviewRepository&MockObject  $reviewRepository;
    private UrlGeneratorInterface&MockObject $urlGenerator;
    private MessagePublisher&MockObject      $messagePublisher;
    private MessageBusInterface&MockObject   $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repositoryRepository = $this->createMock(RepositoryRepository::class);
        $this->reviewRepository     = $this->createMock(CodeReviewRepository::class);
        $this->urlGenerator         = $this->createMock(UrlGeneratorInterface::class);
        $this->messagePublisher     = $this->createMock(MessagePublisher::class);
        $this->bus                  = $this->createMock(MessageBusInterface::class);
    }

    public function testSupports(): void
    {
        $this->expectNoCollaboratorCalls();
        $handler = $this->createHandler('summary-bot', '## Summary');

        static::assertTrue($handler->supports($this->createEvent()));
        static::assertTrue($handler->supports($this->createEvent(action: 'update')));
        static::assertFalse($handler->supports(new PushEvent()));
        static::assertFalse($handler->supports($this->createEvent(noteType: 'Issue')));
        static::assertFalse($handler->supports($this->createEvent(username: 'someone-else')));
        static::assertFalse($handler->supports($this->createEvent(note: 'Other note')));
        static::assertFalse($handler->supports($this->createEvent(system: true)));

        $event           = $this->createEvent();
        $event->position = new Position();
        static::assertFalse($handler->supports($event));
    }

    public function testSupportsWithoutPrefix(): void
    {
        $this->expectNoCollaboratorCalls();

        static::assertTrue($this->createHandler('summary-bot', '')->supports($this->createEvent(note: 'Any note')));
    }

    public function testSupportsDisabledWithoutAuthor(): void
    {
        $this->expectNoCollaboratorCalls();

        static::assertFalse($this->createHandler('', '')->supports($this->createEvent(username: '')));
    }

    /**
     * @throws Throwable
     */
    public function testHandleWithoutRepository(): void
    {
        $this->repositoryRepository->expects($this->once())->method('findByProperty')->with('gitlab-project-id', '123')->willReturn(null);
        $this->reviewRepository->expects($this->never())->method(static::anything());
        $this->urlGenerator->expects($this->never())->method(static::anything());
        $this->messagePublisher->expects($this->never())->method(static::anything());
        $this->bus->expects($this->never())->method(static::anything());

        $this->createHandler('summary-bot', '## Summary')->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testHandleWithInactiveRepository(): void
    {
        $repository = (new Repository())->setId(5)->setActive(false);

        $this->repositoryRepository->expects($this->once())->method('findByProperty')->with('gitlab-project-id', '123')->willReturn($repository);
        $this->reviewRepository->expects($this->never())->method(static::anything());
        $this->urlGenerator->expects($this->never())->method(static::anything());
        $this->messagePublisher->expects($this->never())->method(static::anything());
        $this->bus->expects($this->never())->method(static::anything());

        $this->createHandler('summary-bot', '## Summary')->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testHandlePublishesToReviews(): void
    {
        $repository = (new Repository())->setId(5)->setActive(true)->setDisplayName('Repo');
        $review     = (new CodeReview())->setId(7)->setProjectId(8);

        $this->repositoryRepository->expects($this->once())->method('findByProperty')->with('gitlab-project-id', '123')->willReturn($repository);
        $this->reviewRepository->expects($this->once())->method('findByBranchName')->with(5, 'feature')->willReturn([$review]);
        $this->urlGenerator->expects($this->once())
            ->method('generate')
            ->with(ReviewController::class, ['review' => $review], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('https://example.com/review');
        $this->messagePublisher->expects($this->once())
            ->method('publishToReview')
            ->with(
                static::callback(static function (UpdateMessage $message): bool {
                    static::assertSame(42, $message->eventId);
                    static::assertSame(0, $message->userId);
                    static::assertSame(7, $message->reviewId);
                    static::assertSame(NoteEventSummaryNoteHandler::EVENT_NAME, $message->eventName);
                    static::assertSame('CR-8 - Repo', $message->title);
                    static::assertSame('https://example.com/review', (string)$message->url);

                    return true;
                }),
                $review
            );
        $this->bus->expects($this->once())->method('dispatch')->with(new SummaryNoteCreated(7, 42, 2, 123))->willReturn($this->envelope);

        $this->createHandler('summary-bot', '## Summary')->handle($this->createEvent());
    }

    /**
     * @throws Throwable
     */
    public function testHandleDispatchesSummaryNoteUpdated(): void
    {
        $repository = (new Repository())->setId(5)->setActive(true)->setDisplayName('Repo');
        $review     = (new CodeReview())->setId(7)->setProjectId(8);

        $this->repositoryRepository->expects($this->once())->method('findByProperty')->willReturn($repository);
        $this->reviewRepository->expects($this->once())->method('findByBranchName')->with(5, 'feature')->willReturn([$review]);
        $this->urlGenerator->expects($this->once())->method('generate')->willReturn('https://example.com/review');
        $this->messagePublisher->expects($this->once())->method('publishToReview');
        $this->bus->expects($this->once())->method('dispatch')->with(new SummaryNoteUpdated(7, 42, 2, 123))->willReturn($this->envelope);

        $this->createHandler('summary-bot', '## Summary')->handle($this->createEvent(action: 'update'));
    }

    /**
     * @throws Throwable
     */
    public function testHandleIgnoresOtherAction(): void
    {
        $repository = (new Repository())->setId(5)->setActive(true)->setDisplayName('Repo');
        $review     = (new CodeReview())->setId(7)->setProjectId(8);

        $this->repositoryRepository->expects($this->once())->method('findByProperty')->willReturn($repository);
        $this->reviewRepository->expects($this->once())->method('findByBranchName')->with(5, 'feature')->willReturn([$review]);
        $this->urlGenerator->expects($this->once())->method('generate')->willReturn('https://example.com/review');
        $this->messagePublisher->expects($this->once())->method('publishToReview');
        $this->bus->expects($this->never())->method('dispatch');

        $event         = $this->createEvent();
        $event->action = 'delete'; // @phpstan-ignore assign.propertyType

        $this->createHandler('summary-bot', '## Summary')->handle($event);
    }

    /**
     * @throws Throwable
     */
    public function testHandleDispatchesOnlyForOpenReviews(): void
    {
        $repository   = (new Repository())->setId(5)->setActive(true)->setDisplayName('Repo');
        $reviewA      = (new CodeReview())->setId(7)->setProjectId(8);
        $closedReview = (new CodeReview())->setId(9)->setProjectId(10)->setState(CodeReviewStateType::CLOSED);
        $reviewB      = (new CodeReview())->setId(11)->setProjectId(12);

        $this->repositoryRepository->expects($this->once())->method('findByProperty')->willReturn($repository);
        $this->reviewRepository->expects($this->once())
            ->method('findByBranchName')
            ->with(5, 'feature')
            ->willReturn([$reviewA, $closedReview, $reviewB]);
        $this->urlGenerator->expects($this->exactly(3))->method('generate')->willReturn('https://example.com/review');
        $this->messagePublisher->expects($this->exactly(3))
            ->method('publishToReview')
            ->with(
                ...consecutive(
                    [static::isInstanceOf(UpdateMessage::class), $reviewA],
                    [static::isInstanceOf(UpdateMessage::class), $closedReview],
                    [static::isInstanceOf(UpdateMessage::class), $reviewB],
                )
            );
        $this->bus->expects($this->exactly(2))
            ->method('dispatch')
            ->with(...consecutive([new SummaryNoteCreated(7, 42, 2, 123)], [new SummaryNoteCreated(11, 42, 2, 123)]))
            ->willReturn($this->envelope);

        $this->createHandler('summary-bot', '## Summary')->handle($this->createEvent());
    }

    private function expectNoCollaboratorCalls(): void
    {
        $this->repositoryRepository->expects($this->never())->method(static::anything());
        $this->reviewRepository->expects($this->never())->method(static::anything());
        $this->urlGenerator->expects($this->never())->method(static::anything());
        $this->messagePublisher->expects($this->never())->method(static::anything());
        $this->bus->expects($this->never())->method(static::anything());
    }

    private function createHandler(string $author, string $prefix): NoteEventSummaryNoteHandler
    {
        return new NoteEventSummaryNoteHandler(
            $author,
            $prefix,
            $this->repositoryRepository,
            $this->reviewRepository,
            $this->urlGenerator,
            $this->messagePublisher,
            $this->bus
        );
    }

    /**
     * @param 'Commit'|'MergeRequest'|'Issue'|'Snippet' $noteType
     * @param 'create'|'update'                          $action
     */
    private function createEvent(
        string $noteType = 'MergeRequest',
        string $action = 'create',
        string $username = 'summary-bot',
        string $note = "## Summary\nResult: no issues",
        bool $system = false
    ): NoteEvent {
        $mergeRequest                  = new MergeRequest();
        $mergeRequest->mergeRequestIId = 2;
        $mergeRequest->sourceBranch    = 'feature';
        $mergeRequest->targetBranch    = 'master';

        $user           = new User();
        $user->id       = 1;
        $user->name     = 'Summary bot';
        $user->username = $username;

        $event               = new NoteEvent();
        $event->id           = 42;
        $event->projectId    = 123;
        $event->noteType     = $noteType;
        $event->action       = $action;
        $event->note         = $note;
        $event->system       = $system;
        $event->mergeRequest = $mergeRequest;
        $event->user         = $user;

        return $event;
    }
}

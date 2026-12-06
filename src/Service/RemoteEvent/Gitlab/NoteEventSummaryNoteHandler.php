<?php
declare(strict_types=1);

namespace DR\Review\Service\RemoteEvent\Gitlab;

use DR\Review\Controller\App\Review\ReviewController;
use DR\Review\Doctrine\Type\CodeReviewStateType;
use DR\Review\Entity\Review\CodeReview;
use DR\Review\Message\SummaryNote\SummaryNoteCreated;
use DR\Review\Message\SummaryNote\SummaryNoteUpdated;
use DR\Review\Model\Api\Gitlab\MergeRequest;
use DR\Review\Model\Mercure\UpdateMessage;
use DR\Review\Model\Webhook\Gitlab\NoteEvent;
use DR\Review\Repository\Config\RepositoryRepository;
use DR\Review\Repository\Review\CodeReviewRepository;
use DR\Review\Service\Mercure\MessagePublisher;
use DR\Review\Service\RemoteEvent\RemoteEventHandlerInterface;
use DR\Utils\Assert;
use League\Uri\Http;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * @implements RemoteEventHandlerInterface<NoteEvent>
 */
class NoteEventSummaryNoteHandler implements RemoteEventHandlerInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const EVENT_NAME = 'summary-note-updated';

    public function __construct(
        private readonly string $summaryNoteAuthor,
        private readonly string $summaryNotePrefix,
        private readonly RepositoryRepository $repositoryRepository,
        private readonly CodeReviewRepository $reviewRepository,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly MessagePublisher $messagePublisher,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @phpstan-impure
     */
    public function supports(object $event): bool
    {
        if ($event instanceof NoteEvent === false || $event->noteType !== 'MergeRequest' || $event->system || $event->position !== null) {
            return false;
        }

        return $this->summaryNoteAuthor !== ''
            && $event->user->username === $this->summaryNoteAuthor
            && str_starts_with($event->note, $this->summaryNotePrefix);
    }

    /**
     * @phpstan-param NoteEvent $event
     * @throws Throwable
     */
    public function handle(object $event): void
    {
        Assert::isInstanceOf($event, NoteEvent::class);
        $mergeRequest = Assert::notNull($event->mergeRequest);

        $repository = $this->repositoryRepository->findByProperty('gitlab-project-id', (string)$event->projectId);
        if ($repository === null || $repository->isActive() === false) {
            $this->logger?->info('NoteEventSummaryNoteHandler: no active repository found for project id {id}', ['id' => $event->projectId]);

            return;
        }

        $reviews = $this->reviewRepository->findByBranchName($repository->getId(), $mergeRequest->sourceBranch);
        foreach ($reviews as $review) {
            $message = new UpdateMessage(
                $event->id,
                0,
                $review->getId(),
                self::EVENT_NAME,
                sprintf('CR-%s - %s', $review->getProjectId(), $repository->getDisplayName()),
                'Merge request summary note updated',
                Http::new($this->urlGenerator->generate(ReviewController::class, ['review' => $review], UrlGeneratorInterface::ABSOLUTE_URL))
            );
            $this->messagePublisher->publishToReview($message, $review);

            $this->logger?->info('NoteEventSummaryNoteHandler: published summary note update for CR-{id}', ['id' => $review->getProjectId()]);

            if ($review->getState() === CodeReviewStateType::CLOSED) {
                continue;
            }

            $this->dispatchSummaryNoteEvent($event, $mergeRequest, $review);
        }
    }

    /**
     * @throws Throwable
     */
    private function dispatchSummaryNoteEvent(NoteEvent $event, MergeRequest $mergeRequest, CodeReview $review): void
    {
        $message = match ($event->action) {
            'create' => new SummaryNoteCreated($review->getId(), $event->id, $mergeRequest->mergeRequestIId, $event->projectId),
            'update' => new SummaryNoteUpdated($review->getId(), $event->id, $mergeRequest->mergeRequestIId, $event->projectId),
            default  => null,
        };

        if ($message === null) {
            $this->logger?->info(
                'NoteEventSummaryNoteHandler: no summary note event for action {action} on CR-{id}',
                ['action' => $event->action, 'id' => $review->getProjectId()]
            );

            return;
        }

        $this->bus->dispatch($message);
        $this->logger?->info(
            'NoteEventSummaryNoteHandler: dispatched {name} for CR-{id}',
            ['name' => $message->getName(), 'id' => $review->getProjectId()]
        );
    }
}

<?php
declare(strict_types=1);

namespace DR\Review\Service\RemoteEvent\Gitlab;

use DR\Review\Entity\Review\CommentModificationEnum;
use DR\Review\Entity\Review\CommentStateEnum;
use DR\Review\Model\Webhook\Gitlab\MergeRequestEvent;
use DR\Review\Repository\Config\RepositoryRepository;
use DR\Review\Repository\Review\CommentRepository;
use DR\Review\Service\Api\Gitlab\Discussions;
use DR\Review\Service\RemoteEvent\RemoteEventHandlerInterface;
use DR\Utils\Assert;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Throwable;

/**
 * @implements RemoteEventHandlerInterface<MergeRequestEvent>
 */
class UpdatedMergeRequestEventHandler implements RemoteEventHandlerInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly RepositoryRepository $repositoryRepository,
        private readonly CommentRepository $commentRepository,
        private readonly Discussions $discussions,
    ) {
    }

    /**
     * @phpstan-impure
     */
    public function supports(object $event): bool
    {
        return $event instanceof MergeRequestEvent && $event->action === 'update';
    }

    /**
     * @phpstan-param MergeRequestEvent $event
     * @throws Throwable
     */
    public function handle(object $event): void
    {
        Assert::isInstanceOf($event, MergeRequestEvent::class);
        $context    = ['projectId' => $event->project->id, 'mergeRequestIId' => $event->iid];
        $repository = $this->repositoryRepository->findByProperty('gitlab-project-id', (string)$event->project->id);
        if ($repository === null || $repository->isActive() === false) {
            $this->logger?->debug('UpdatedMergeRequestEventHandler: skipping unknown or inactive repository', $context);

            return;
        }

        // Consume every page before mutating entities: a failed fetch must leave local states unchanged.
        $states = $this->getResolutionStates($event->project->id, $event->iid);
        if ($states === []) {
            $this->logger?->debug('UpdatedMergeRequestEventHandler: no discussion resolution states found', $context);

            return;
        }

        $comments     = $this->commentRepository->findBy(['extReferenceId' => array_keys($states)]);
        $updatedCount = 0;
        foreach ($comments as $comment) {
            $state = $states[$comment->getExtReferenceId() ?? ''] ?? null;
            if ($state === null || $comment->getState() === $state) {
                continue;
            }

            $comment->setState($state)->setModifiedBy(CommentModificationEnum::Gitlab);
            ++$updatedCount;
        }
        $this->logger?->debug('UpdatedMergeRequestEventHandler: comments updated', $context + ['updatedCount' => $updatedCount]);
    }

    /**
     * @return array<string, CommentStateEnum>
     * @throws Throwable
     */
    private function getResolutionStates(int $projectId, int $mergeRequestIId): array
    {
        $states = [];
        foreach ($this->discussions->getDiscussions($projectId, $mergeRequestIId) as $discussion) {
            foreach ($discussion->getNotes() as $note) {
                if ($note->resolvable && $note->resolved !== null) {
                    $referenceId          = sprintf('%d:%s:%d', $mergeRequestIId, $discussion->id, $note->id);
                    $states[$referenceId] = $note->resolved ? CommentStateEnum::Resolved : CommentStateEnum::Open;
                }
            }
        }

        return $states;
    }
}

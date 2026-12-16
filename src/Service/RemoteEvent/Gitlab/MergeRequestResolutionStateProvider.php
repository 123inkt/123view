<?php
declare(strict_types=1);

namespace DR\Review\Service\RemoteEvent\Gitlab;

use DR\Review\Entity\Review\CommentStateEnum;
use DR\Review\Service\Api\Gitlab\Discussions;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Throwable;

class MergeRequestResolutionStateProvider implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(private readonly Discussions $discussions)
    {
    }

    /**
     * @return array<string, CommentStateEnum>
     * @throws Throwable
     */
    public function getResolutionStates(int $projectId, int $mergeRequestIId): array
    {
        $context = ['projectId' => $projectId, 'mergeRequestIId' => $mergeRequestIId];
        $this->logger?->debug('MergeRequestResolutionStateProvider: fetching discussion resolution states', $context);
        $states = [];
        foreach ($this->discussions->getDiscussions($projectId, $mergeRequestIId) as $discussion) {
            foreach ($discussion->getNotes() as $note) {
                $referenceId = sprintf('%d:%s:%d', $mergeRequestIId, $discussion->id, $note->id);
                $noteContext = $context + ['referenceId' => $referenceId];
                if ($note->resolvable === false) {
                    $this->logger?->debug('MergeRequestResolutionStateProvider: skipping non-resolvable note', $noteContext);
                    continue;
                }
                if ($note->resolved === null) {
                    $this->logger?->debug('MergeRequestResolutionStateProvider: skipping note without resolution state', $noteContext);
                    continue;
                }
                $states[$referenceId] = $note->resolved ? CommentStateEnum::Resolved : CommentStateEnum::Open;
                $this->logger?->debug(
                    'MergeRequestResolutionStateProvider: found note resolution state',
                    $noteContext + ['state' => $states[$referenceId]->value]
                );
            }
        }

        $this->logger?->debug('MergeRequestResolutionStateProvider: discussion resolution states fetched', $context + ['count' => count($states)]);

        return $states;
    }
}

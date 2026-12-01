<?php
declare(strict_types=1);

namespace DR\Review\Message\SummaryNote;

use DR\Review\Message\AsyncMessageInterface;

class SummaryNoteCreated implements AsyncMessageInterface, SummaryNoteEventInterface
{
    public const NAME = 'summary-note-created';

    public function __construct(
        public readonly int $reviewId,
        public readonly int $noteId,
        public readonly int $mergeRequestIid,
        public readonly int $projectId
    ) {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getReviewId(): int
    {
        return $this->reviewId;
    }

    /**
     * @inheritDoc
     */
    public function getPayload(): array
    {
        return [
            'reviewId'        => $this->reviewId,
            'noteId'          => $this->noteId,
            'mergeRequestIid' => $this->mergeRequestIid,
            'projectId'       => $this->projectId
        ];
    }
}

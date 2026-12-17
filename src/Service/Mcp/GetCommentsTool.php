<?php

declare(strict_types=1);

namespace DR\Review\Service\Mcp;

use DR\Review\Entity\Review\Comment;
use DR\Review\Exception\Review\CodeReviewNotFoundException;
use DR\Review\Repository\Mcp\CodeReviewRepository;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;

#[McpTool('get_code_review_comments', 'Get all comments on the given review')]
readonly class GetCommentsTool
{
    public function __construct(private CodeReviewRepository $reviewRepository)
    {
    }

    /**
     * @return array<array{
     *     commentId: int,
     *     message: string,
     *     state: string,
     *     file: string|null,
     *     line: int,
     *     author: array{
     *         userId: int,
     *         name: string,
     *         email: non-empty-string
     *     },
     *     createdAt: string
     * }>
     */
    public function __invoke(#[Schema(description: 'The CODE_REVIEW_ID of the code review')] int $codeReviewId): array
    {
        $review = $this->reviewRepository->find($codeReviewId);
        if ($review === null) {
            throw new CodeReviewNotFoundException($codeReviewId);
        }

        return array_map(
            static function (Comment $comment) {
                $lineReference = $comment->getLineReference();

                return [
                    'commentId' => $comment->getId(),
                    'message'   => $comment->getMessage(),
                    'state'     => $comment->getState()->value,
                    'file'      => $lineReference->newPath ?? $lineReference->oldPath,
                    'line'      => $lineReference->lineAfter,
                    'author'    => [
                        'userId' => $comment->getUser()->getId(),
                        'name'   => $comment->getUser()->getName(),
                        'email'  => $comment->getUser()->getEmail(),
                    ],
                    'createdAt' => $comment->getCreateTimestamp()->format('c'),
                ];
            },
            $review->getComments()->toArray()
        );
    }
}

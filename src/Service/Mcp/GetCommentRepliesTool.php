<?php
declare(strict_types=1);

namespace DR\Review\Service\Mcp;

use DR\Review\Entity\Review\CommentReply;
use DR\Review\Exception\Review\CommentNotFoundException;
use DR\Review\Repository\Review\CommentRepository;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Throwable;

#[McpTool('get_comment_replies', 'Returns all the replies to a specific comment')]
readonly class GetCommentRepliesTool
{
    public function __construct(private CommentRepository $commentRepository)
    {
    }

    /**
     * @return array<int, array{
     *     replyId: int,
     *     commentId: int,
     *     message: string,
     *     author: array{userId: int, name: string, email: string},
     *     createdAt: string
     * }>
     * @throws Throwable
     */
    public function __invoke(#[Schema(description: 'The id of the comment to list replies for', minimum: 1)] int $commentId): array
    {
        $comment = $this->commentRepository->find($commentId);
        if ($comment === null) {
            throw new CommentNotFoundException($commentId);
        }

        return array_map(
            static fn(CommentReply $reply): array => [
                'replyId'   => $reply->getId(),
                'commentId' => $reply->getComment()->getId(),
                'message'   => $reply->getMessage(),
                'author'    => [
                    'userId' => $reply->getUser()->getId(),
                    'name'   => $reply->getUser()->getName(),
                    'email'  => $reply->getUser()->getEmail(),
                ],
                'createdAt' => $reply->getCreateTimestamp()->format('c'),
            ],
            $comment->getReplies()->toArray()
        );
    }
}

<?php
declare(strict_types=1);

namespace KramKit\Blog\Api\Data;

/** @api */
class Comment
{
    public function __construct(
        private readonly int $id,
        private readonly int $postId,
        private readonly int $storeId,
        private readonly int $parentId,
        private readonly string $name,
        private readonly string $body,
        private readonly string $status,
        private readonly string $createdAt,
        private readonly string $postTitle
    ) {
    }

    /** @return int */
    public function getId(): int
    {
        return $this->id;
    }

    /** @return int */
    public function getPostId(): int
    {
        return $this->postId;
    }

    /** @return int */
    public function getStoreId(): int
    {
        return $this->storeId;
    }

    /** @return int */
    public function getParentId(): int
    {
        return $this->parentId;
    }

    /** @return string */
    public function getName(): string
    {
        return $this->name;
    }

    /** @return string */
    public function getBody(): string
    {
        return $this->body;
    }

    /** @return string */
    public function getStatus(): string
    {
        return $this->status;
    }

    /** @return string */
    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    /** @return string */
    public function getPostTitle(): string
    {
        return $this->postTitle;
    }
}

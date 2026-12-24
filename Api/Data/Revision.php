<?php
declare(strict_types=1);

namespace KramKit\Blog\Api\Data;

/** @api */
class Revision
{
    public function __construct(
        private readonly int $version,
        private readonly string $actor,
        private readonly string $createdAt,
        private readonly string $title,
        private readonly string $status
    ) {
    }

    /** @return int */
    public function getVersion(): int
    {
        return $this->version;
    }

    /** @return string */
    public function getActor(): string
    {
        return $this->actor;
    }

    /** @return string */
    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    /** @return string */
    public function getTitle(): string
    {
        return $this->title;
    }

    /** @return string */
    public function getStatus(): string
    {
        return $this->status;
    }
}

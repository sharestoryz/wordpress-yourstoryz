<?php

declare(strict_types=1);

namespace YourStoryz\Api;

/**
 * A story as the API returns it. The department is the one it was fetched from; null for the company's own stories.
 */
final readonly class SourceStory
{
    public function __construct(
        public int $id,
        public string $title,
        public string $description,
        public SourceVideo $video,
        public ?string $author,
        public string $createdAt,
        public string $updatedAt,
        public ?int $departmentId = null,
        public string $departmentName = '',
    ) {}
}

<?php

declare(strict_types=1);

namespace YourStoryz;

use YourStoryz\Api\ApiException;
use YourStoryz\Api\GatewayProvider;
use YourStoryz\Api\SourceStory;
use YourStoryz\Api\StoryMapper;

final class StoryCatalog
{
    public const TTL = 600;

    /**
     * Part of the transient key. Raise it when the cached payload changes shape, so older rows are ignored.
     */
    private const CACHE_VERSION = 3;

    public function __construct(
        private readonly GatewayProvider $gateways,
        private readonly SourceSettings $sourceSettings,
        private readonly StoryMapper $mapper = new StoryMapper,
    ) {}

    /**
     * Fetches the company's own stories and those of each chosen department; a department that no longer exists is
     * skipped. Caches the raw API payload (plain arrays), not mapped objects: serialized objects break when their class
     * changes. Each set keeps the department it came from, null for the company's own stories.
     *
     * @return array{stories: list<SourceStory>, skipped: int}
     *
     * @throws ApiException
     */
    public function load(Source $source): array
    {
        $key = $this->key($source);
        $sets = get_transient($key);

        if (! is_array($sets)) {
            $gateway = $this->gateways->gateway();
            $departments = match ($source->departments) {
                Source::DEPARTMENTS_ALL => $this->sourceSettings->departments($source->companyId),
                Source::DEPARTMENTS_SELECTED => array_filter(
                    $this->sourceSettings->departments($source->companyId),
                    fn (array $department): bool => in_array($department['id'], $source->departmentIds, true),
                ),
                default => [],
            };

            $sets = $source->includeCompany ? [['department' => null, 'stories' => $gateway->companyStories($source->companyId)]] : [];

            foreach ($departments as $department) {
                $sets[] = ['department' => $department, 'stories' => $gateway->departmentStories($department['id'])];
            }

            set_transient($key, $sets, self::TTL);
        }

        $stories = [];
        $skipped = 0;

        foreach ($sets as $set) {
            foreach ($set['stories'] as $rawStory) {
                $story = $this->mapper->map($rawStory, $set['department']);

                if ($story === null) {
                    $skipped++;
                } else {
                    $stories[$story->id] ??= $story;
                }
            }
        }

        return ['stories' => array_values($stories), 'skipped' => $skipped];
    }

    /**
     * Also drops the cached department list, so a department added in YourStoryz is fetched with "all departments".
     */
    public function refresh(Source $source): void
    {
        delete_transient($this->key($source));
        $this->sourceSettings->refreshDepartments($source->companyId);
    }

    private function key(Source $source): string
    {
        return sprintf(
            'yourstoryz_stories_v%d_%s_%d_%s',
            self::CACHE_VERSION,
            $this->gateways->tokenHash(),
            $source->companyId,
            substr(md5(serialize([$source->includeCompany, $source->departments, $source->departmentIds])), 0, 8),
        );
    }
}

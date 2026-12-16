<?php

declare(strict_types=1);

namespace YourStoryz;

/**
 * What the import fetches from one company: its own stories, and the stories of none, all or some of its departments.
 * The API keeps the two apart: a company's stories never include those of its departments.
 */
final readonly class Source
{
    public const DEPARTMENTS_NONE = 'none';

    public const DEPARTMENTS_ALL = 'all';

    public const DEPARTMENTS_SELECTED = 'selected';

    public const DEPARTMENT_MODES = [
        self::DEPARTMENTS_NONE,
        self::DEPARTMENTS_ALL,
        self::DEPARTMENTS_SELECTED,
    ];

    /**
     * @param  list<int>  $departmentIds  Only used with DEPARTMENTS_SELECTED.
     */
    public function __construct(
        public int $companyId,
        public bool $includeCompany = true,
        public string $departments = self::DEPARTMENTS_NONE,
        public array $departmentIds = [],
    ) {}

    public function importsNothing(): bool
    {
        return ! $this->includeCompany && match ($this->departments) {
            self::DEPARTMENTS_ALL => false,
            self::DEPARTMENTS_SELECTED => $this->departmentIds === [],
            default => true,
        };
    }
}

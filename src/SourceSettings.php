<?php

declare(strict_types=1);

namespace YourStoryz;

use YourStoryz\Api\ApiException;
use YourStoryz\Api\GatewayProvider;

final class SourceSettings
{
    public const OPTION = 'yourstoryz_source';

    public const TTL = 600;

    public function __construct(
        private readonly GatewayProvider $gateways,
    ) {}

    /**
     * Reads the stored source. A source saved before departments could be combined holds one company_id and an optional
     * department_id: without a department it imported the company's own stories, with one only that department's.
     */
    public function source(): ?Source
    {
        $stored = get_option(self::OPTION);

        if (! is_array($stored) || ! isset($stored['company_id'])) {
            return null;
        }

        if (! array_key_exists('departments', $stored)) {
            $departmentId = (int) ($stored['department_id'] ?? 0);

            return $departmentId > 0
                ? new Source((int) $stored['company_id'], false, Source::DEPARTMENTS_SELECTED, [$departmentId])
                : new Source((int) $stored['company_id']);
        }

        $departments = in_array($stored['departments'], Source::DEPARTMENT_MODES, true) ? $stored['departments'] : Source::DEPARTMENTS_NONE;

        return new Source(
            (int) $stored['company_id'],
            (bool) ($stored['include_company'] ?? true),
            $departments,
            $departments === Source::DEPARTMENTS_SELECTED ? array_values(array_map(intval(...), (array) ($stored['department_ids'] ?? []))) : [],
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     *
     * @throws ApiException
     */
    public function companies(): array
    {
        $key = $this->companiesKey();
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $companies = $this->gateways->gateway()->companies();
        set_transient($key, $companies, self::TTL);

        return $companies;
    }

    /**
     * @return list<array{id: int, name: string}>
     *
     * @throws ApiException
     */
    public function departments(int $companyId): array
    {
        $key = $this->departmentsKey($companyId);
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $departments = $this->gateways->gateway()->departments($companyId);
        set_transient($key, $departments, self::TTL);

        return $departments;
    }

    /**
     * Stores the source when its company and selected departments exist in the fetched lists and it imports something.
     *
     * @throws ApiException
     */
    public function save(Source $source): bool
    {
        if ($source->importsNothing() || ! in_array($source->departments, Source::DEPARTMENT_MODES, true)) {
            return false;
        }

        if (! in_array($source->companyId, array_column($this->companies(), 'id'), true)) {
            return false;
        }

        $departmentIds = $source->departments === Source::DEPARTMENTS_SELECTED ? array_values(array_unique($source->departmentIds)) : [];

        if ($departmentIds !== [] && array_diff($departmentIds, array_column($this->departments($source->companyId), 'id')) !== []) {
            return false;
        }

        update_option(self::OPTION, [
            'company_id' => $source->companyId,
            'include_company' => $source->includeCompany,
            'departments' => $source->departments,
            'department_ids' => $departmentIds,
        ], false);

        return true;
    }

    public function refresh(): void
    {
        $cached = get_transient($this->companiesKey());

        foreach (is_array($cached) ? array_column($cached, 'id') : [] as $companyId) {
            $this->refreshDepartments((int) $companyId);
        }

        $source = $this->source();

        if ($source !== null) {
            $this->refreshDepartments($source->companyId);
        }

        delete_transient($this->companiesKey());
    }

    public function refreshDepartments(int $companyId): void
    {
        delete_transient($this->departmentsKey($companyId));
    }

    private function companiesKey(): string
    {
        return 'yourstoryz_companies_'.$this->gateways->tokenHash();
    }

    private function departmentsKey(int $companyId): string
    {
        return 'yourstoryz_departments_'.$companyId.'_'.$this->gateways->tokenHash();
    }
}

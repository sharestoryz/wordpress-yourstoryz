<?php

declare(strict_types=1);

namespace YourStoryz\Admin;

use YourStoryz\Api\ApiException;
use YourStoryz\Source;
use YourStoryz\SourceSettings;

/**
 * Resolves what the "Bron" step shows: the lists to choose from, the current choice and a problem to report.
 */
final class SourceSection
{
    public function __construct(
        private readonly SourceSettings $source,
    ) {}

    /**
     * When the departments cannot be loaded the fields would post an incomplete choice and change the import, so the
     * template leaves them out. Without a saved source the company's own stories are on and no department is chosen.
     *
     * @return array{
     *     companies: list<array{id: int, name: string}>,
     *     departments: list<array{id: int, name: string}>,
     *     company: int,
     *     include_company: bool,
     *     department_mode: string,
     *     department_ids: list<int>,
     *     notice: array{type: string, message: string}|null,
     *     departments_failed: bool,
     * }
     */
    public function view(): array
    {
        $view = [
            'companies' => [],
            'departments' => [],
            'company' => 0,
            'include_company' => true,
            'department_mode' => Source::DEPARTMENTS_NONE,
            'department_ids' => [],
            'notice' => null,
            'departments_failed' => false,
        ];

        try {
            $companies = $this->source->companies();
        } catch (ApiException $exception) {
            return ['notice' => ['type' => 'error', 'message' => $exception->userMessage()]] + $view;
        }

        if ($companies === []) {
            return ['notice' => ['type' => 'warning', 'message' => __('This account does not belong to any company', 'yourstoryz')]] + $view;
        }

        $saved = $this->source->source();
        $savedIsAvailable = $saved !== null && in_array($saved->companyId, array_column($companies, 'id'), true);

        $view['companies'] = $companies;
        $view['company'] = match (true) {
            $savedIsAvailable => $saved->companyId,
            count($companies) === 1 => $companies[0]['id'],
            default => 0,
        };

        if ($savedIsAvailable) {
            $view['include_company'] = $saved->includeCompany;
            $view['department_mode'] = $saved->departments;
            $view['department_ids'] = $saved->departmentIds;
        }

        if ($saved !== null && ! $savedIsAvailable) {
            $view['notice'] = ['type' => 'warning', 'message' => __('The saved company is no longer available; choose a new one.', 'yourstoryz')];
        }

        if ($view['company'] !== 0) {
            try {
                $view['departments'] = $this->source->departments($view['company']);
            } catch (ApiException) {
                $view['departments_failed'] = true;
                $view['notice'] = ['type' => 'error', 'message' => __('Departments could not be loaded; the source was not changed.', 'yourstoryz')];

                return $view;
            }
        }

        if (array_diff($view['department_ids'], array_column($view['departments'], 'id')) !== []) {
            $view['notice'] = ['type' => 'warning', 'message' => __('A selected department is no longer available; its stories are not imported.', 'yourstoryz')];
        }

        return $view;
    }
}

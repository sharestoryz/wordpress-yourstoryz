<?php

declare(strict_types=1);

namespace YourStoryz\Admin;

use YourStoryz\Api\ApiException;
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
     * @return array{
     *     companies: list<array{id: int, name: string}>,
     *     departments: list<array{id: int, name: string}>,
     *     company: int,
     *     department: int|null,
     *     notice: array{type: string, message: string}|null,
     *     departments_failed: bool,
     * }
     *
     * When the departments cannot be loaded the select would post "entire company" and widen the import, so the template leaves the fields out.
     */
    public function view(): array
    {
        $view = ['companies' => [], 'departments' => [], 'company' => 0, 'department' => null, 'notice' => null, 'departments_failed' => false];

        try {
            $companies = $this->source->companies();
        } catch (ApiException $exception) {
            return ['notice' => ['type' => 'error', 'message' => $exception->userMessage()]] + $view;
        }

        if ($companies === []) {
            return ['notice' => ['type' => 'warning', 'message' => __('This account does not belong to any company', 'yourstoryz')]] + $view;
        }

        $saved = $this->source->get();
        $companyIds = array_column($companies, 'id');
        $savedIsAvailable = $saved !== null && in_array($saved['company_id'], $companyIds, true);

        $view['companies'] = $companies;
        $view['company'] = match (true) {
            $savedIsAvailable => $saved['company_id'],
            count($companies) === 1 => $companies[0]['id'],
            default => 0,
        };
        $view['department'] = $savedIsAvailable ? $saved['department_id'] : null;

        if ($saved !== null && ! $savedIsAvailable) {
            $view['notice'] = ['type' => 'warning', 'message' => __('The saved company is no longer available; choose a new one.', 'yourstoryz')];
        }

        if ($view['company'] !== 0) {
            try {
                $view['departments'] = $this->source->departments($view['company']);
            } catch (ApiException) {
                $view['departments_failed'] = true;
                $view['notice'] = ['type' => 'error', 'message' => __('Departments could not be loaded; the source was not changed.', 'yourstoryz')];
            }
        }

        return $view;
    }
}

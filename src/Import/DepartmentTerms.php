<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use WP_Error;
use WP_Term;
use YourStoryz\PostType;
use YourStoryz\StoryMeta;

/**
 * Links each YourStoryz department to a department term through the term meta DEPARTMENT_ID. A renamed department
 * gets its new name but keeps its slug, so the URL of its page does not change. Keeps the term ids of one run.
 */
final class DepartmentTerms
{
    /** @var array<int, int> department id => term id */
    private array $termIds = [];

    public function termId(int $departmentId, string $name): int|WP_Error
    {
        if (isset($this->termIds[$departmentId])) {
            return $this->termIds[$departmentId];
        }

        $termIds = get_terms([
            'taxonomy' => PostType::DEPARTMENT,
            'hide_empty' => false,
            'fields' => 'ids',
            'number' => 1,
            'meta_key' => StoryMeta::DEPARTMENT_ID,
            'meta_value' => (string) $departmentId,
        ]);

        if (is_array($termIds) && $termIds !== []) {
            $termId = (int) $termIds[0];
            $term = get_term($termId, PostType::DEPARTMENT);

            if ($term instanceof WP_Term && $name !== '' && $term->name !== $name) {
                wp_update_term($termId, PostType::DEPARTMENT, ['name' => $name]);
            }

            return $this->termIds[$departmentId] = $termId;
        }

        $created = wp_insert_term($name, PostType::DEPARTMENT, ['slug' => sanitize_title($name)]);

        if ($created instanceof WP_Error && $created->get_error_code() === 'term_exists') {
            $created = wp_insert_term($name, PostType::DEPARTMENT, ['slug' => sanitize_title($name).'-'.$departmentId]);
        }

        if ($created instanceof WP_Error) {
            return $created;
        }

        $termId = (int) $created['term_id'];
        add_term_meta($termId, StoryMeta::DEPARTMENT_ID, (string) $departmentId, true);

        return $this->termIds[$departmentId] = $termId;
    }
}

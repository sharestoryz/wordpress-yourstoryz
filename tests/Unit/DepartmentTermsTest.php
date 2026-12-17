<?php

use Brain\Monkey\Functions;
use YourStoryz\Import\DepartmentTerms;

function departmentTerm(int $id, string $name): WP_Term
{
    $term = new WP_Term;
    $term->term_id = $id;
    $term->name = $name;

    return $term;
}

beforeEach(function () {
    $this->lookups = [];
    $this->found = [];
    $this->inserts = [];
    $this->insertResults = [];
    $this->termMeta = [];
    $this->updates = [];

    Functions\when('sanitize_title')->alias(fn (string $title): string => strtolower(str_replace(' ', '-', $title)));
    Functions\when('get_terms')->alias(function (array $arguments) {
        $this->lookups[] = $arguments;

        return $this->found;
    });
    Functions\when('get_term')->alias(fn (int $id) => departmentTerm($id, 'IBC 2025'));
    Functions\when('wp_update_term')->alias(function (int $id, string $taxonomy, array $arguments) {
        $this->updates[] = [$id, $taxonomy, $arguments];

        return ['term_id' => $id];
    });
    Functions\when('wp_insert_term')->alias(function (string $name, string $taxonomy, array $arguments) {
        $this->inserts[] = [$name, $taxonomy, $arguments];

        return array_shift($this->insertResults) ?? ['term_id' => 40, 'term_taxonomy_id' => 41];
    });
    Functions\when('add_term_meta')->alias(function (int $id, string $key, string $value, bool $unique) {
        $this->termMeta[$id] = [$key, $value, $unique];

        return 1;
    });
});

it('finds the term of a department by its id and asks for it once per run', function () {
    $this->found = [12];
    $terms = new DepartmentTerms;

    expect($terms->termId(5, 'IBC 2025'))->toBe(12)
        ->and($terms->termId(5, 'IBC 2025'))->toBe(12)
        ->and($this->lookups)->toHaveCount(1)
        ->and($this->lookups[0])->toMatchArray([
            'taxonomy' => 'yourstoryz_department',
            'hide_empty' => false,
            'meta_key' => '_ysz_department_id',
            'meta_value' => '5',
        ])
        ->and($this->updates)->toBe([])
        ->and($this->inserts)->toBe([]);
});

it('renames the term of a renamed department and keeps its slug', function () {
    $this->found = [12];

    (new DepartmentTerms)->termId(5, 'IBC 2026');

    expect($this->updates)->toBe([[12, 'yourstoryz_department', ['name' => 'IBC 2026']]]);
});

it('creates a term for a new department and links it', function () {
    expect((new DepartmentTerms)->termId(5, 'IBC 2025'))->toBe(40)
        ->and($this->inserts)->toBe([['IBC 2025', 'yourstoryz_department', ['slug' => 'ibc-2025']]])
        ->and($this->termMeta[40])->toBe(['_ysz_department_id', '5', true]);
});

it('adds the department id to the slug when a term with the same name exists', function () {
    $this->insertResults = [new WP_Error('term_exists', 'A term with the name provided already exists.')];

    expect((new DepartmentTerms)->termId(5, 'IBC 2025'))->toBe(40)
        ->and(array_column($this->inserts, 2))->toBe([['slug' => 'ibc-2025'], ['slug' => 'ibc-2025-5']]);
});

it('returns the error when the term cannot be created', function () {
    $this->insertResults = [new WP_Error('empty_term_name', 'A name is required for this term.')];

    expect((new DepartmentTerms)->termId(5, ''))->toBeInstanceOf(WP_Error::class)
        ->and($this->termMeta)->toBe([]);
});

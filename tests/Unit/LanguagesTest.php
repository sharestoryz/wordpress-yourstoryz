<?php

const YOURSTORYZ_TEST_ROOT = __DIR__.'/../..';

/**
 * Reads a PO or POT file into entries keyed by context and msgid, joined like gettext does.
 *
 * @return array<string, array{msgid: string, plural: ?string, translations: array<int, string>}>
 */
function yourstoryzPoEntries(string $file): array
{
    $entries = [];
    $current = ['context' => null, 'msgid' => null, 'plural' => null, 'translations' => []];
    $field = null;
    $store = function () use (&$entries, &$current): void {
        if ($current['msgid'] !== null && $current['msgid'] !== '') {
            $key = ($current['context'] !== null ? $current['context']."\x04" : '').$current['msgid'];
            $entries[$key] = ['msgid' => $current['msgid'], 'plural' => $current['plural'], 'translations' => $current['translations']];
        }
        $current = ['context' => null, 'msgid' => null, 'plural' => null, 'translations' => []];
    };

    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^(msgctxt|msgid|msgid_plural|msgstr(?:\[(\d+)\])?) "(.*)"$/', $line, $match) === 1) {
            if ($match[1] === 'msgctxt' || ($match[1] === 'msgid' && $current['msgid'] !== null)) {
                $store();
            }
            $field = $match[1] === 'msgstr' ? 'msgstr[0]' : $match[1];
            $value = stripcslashes($match[3]);
            match (true) {
                $field === 'msgctxt' => $current['context'] = $value,
                $field === 'msgid' => $current['msgid'] = $value,
                $field === 'msgid_plural' => $current['plural'] = $value,
                default => $current['translations'][(int) ($match[2] ?? 0)] = $value,
            };

            continue;
        }

        if (preg_match('/^"(.*)"$/', $line, $match) === 1 && $field !== null) {
            $value = stripcslashes($match[1]);
            match (true) {
                $field === 'msgctxt' => $current['context'] .= $value,
                $field === 'msgid' => $current['msgid'] .= $value,
                $field === 'msgid_plural' => $current['plural'] .= $value,
                default => $current['translations'][(int) substr($field, 7, -1)] .= $value,
            };
        }
    }

    $store();

    return $entries;
}

/**
 * @return array<int, string>
 */
function yourstoryzPlaceholders(string $text): array
{
    preg_match_all('/%(?:\d+\$)?[sd]/', $text, $matches);
    sort($matches[0]);

    return $matches[0];
}

it('lists every translatable string of the plugin in the POT file', function () {
    $sources = [
        YOURSTORYZ_TEST_ROOT.'/YourStoryz.php',
        ...glob(YOURSTORYZ_TEST_ROOT.'/src/{,*/}*.php', GLOB_BRACE),
        ...glob(YOURSTORYZ_TEST_ROOT.'/templates/{,*/}*.php', GLOB_BRACE),
        ...glob(YOURSTORYZ_TEST_ROOT.'/blocks/*/editor.js'),
    ];
    $strings = [];

    foreach ($sources as $source) {
        preg_match_all("/\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e|_n)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($source), $matches);
        foreach ($matches[1] as $raw) {
            $strings[] = str_replace(["\\'", '\\\\'], ["'", '\\'], $raw);
        }
    }

    foreach (glob(YOURSTORYZ_TEST_ROOT.'/blocks/*/block.json') as $blockFile) {
        $block = json_decode(file_get_contents($blockFile), true);
        $strings[] = "block title\x04".$block['title'];
        $strings[] = "block description\x04".$block['description'];
    }

    $missing = array_diff(array_unique($strings), array_keys(yourstoryzPoEntries(YOURSTORYZ_TEST_ROOT.'/languages/yourstoryz.pot')));

    expect($missing)->toBe([]);
});

it('translates every string with the same placeholders', function (string $locale) {
    $template = yourstoryzPoEntries(YOURSTORYZ_TEST_ROOT.'/languages/yourstoryz.pot');
    $translations = yourstoryzPoEntries(YOURSTORYZ_TEST_ROOT."/languages/yourstoryz-{$locale}.po");
    $problems = [];

    foreach ($template as $key => $entry) {
        $translated = $translations[$key]['translations'] ?? [];
        $expectedCount = $entry['plural'] === null ? 1 : 2;

        if (count(array_filter($translated, fn (string $translation): bool => $translation !== '')) < $expectedCount) {
            $problems[] = "untranslated: {$entry['msgid']}";

            continue;
        }

        foreach ($translated as $translation) {
            if (yourstoryzPlaceholders($translation) !== yourstoryzPlaceholders($entry['msgid'])) {
                $problems[] = "placeholders differ: {$entry['msgid']} -> {$translation}";
            }
        }
    }

    expect($problems)->toBe([])
        ->and(array_keys($translations))->toEqualCanonicalizing(array_keys($template));
})->with(['nl_NL', 'de_DE', 'fr_FR']);

it('ships compiled translations for PHP and the block editor scripts with strings', function (string $locale) {
    $moFile = YOURSTORYZ_TEST_ROOT."/languages/yourstoryz-{$locale}.mo";
    $poEntries = yourstoryzPoEntries(YOURSTORYZ_TEST_ROOT."/languages/yourstoryz-{$locale}.po");

    expect($moFile)->toBeFile()
        ->and(unpack('V', file_get_contents($moFile), 8)[1])->toBe(count($poEntries) + 1);

    foreach (glob(YOURSTORYZ_TEST_ROOT.'/blocks/*/editor.js') as $script) {
        if (! str_contains(file_get_contents($script), '__(')) {
            continue;
        }

        $relativePath = substr(realpath($script), strlen(realpath(YOURSTORYZ_TEST_ROOT)) + 1);

        expect(YOURSTORYZ_TEST_ROOT."/languages/yourstoryz-{$locale}-".md5($relativePath).'.json')->toBeFile();
    }
})->with(['nl_NL', 'de_DE', 'fr_FR']);

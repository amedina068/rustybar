<?php

namespace App\Support;

use RuntimeException;

/**
 * The setup snippets of the official Sentry and Rollbar SDKs.
 *
 * resources/data/sdk-snippets.json holds the text. The first-run page of a
 * project shows it with the values of the project. README.md shows it with
 * example values, between the sdk-snippets markers. A test makes sure that
 * the two copies are the same. scripts/sync-readme-snippets.php writes the
 * README block.
 *
 * The class uses no Laravel helper, so the sync script can use it without
 * the framework.
 */
class SdkSnippets
{
    public const README_START = '<!-- sdk-snippets:start -->';

    public const README_END = '<!-- sdk-snippets:end -->';

    public static function path(): string
    {
        return dirname(__DIR__, 2).'/resources/data/sdk-snippets.json';
    }

    /**
     * @return array{placeholders: array<string, array{description: string, readme: string}>, groups: list<array{id: string, label: string, summary: string, snippets: list<array{id: string, label: string, package: string, note?: string, steps: list<array{title: string, language: string, code: string}>}>}>, test_event: array{title: string, description: string, language: string, code: string}}
     */
    public static function data(): array
    {
        $data = json_decode((string) file_get_contents(self::path()), true);

        if (! is_array($data) || ! isset($data['groups'], $data['placeholders'], $data['test_event'])) {
            throw new RuntimeException('The file resources/data/sdk-snippets.json is not valid.');
        }

        return $data;
    }

    /**
     * The groups and the test event, with each {{PLACEHOLDER}} replaced.
     *
     * @param  array<string, string>  $values
     * @return array{groups: list<array{id: string, label: string, summary: string, snippets: list<array{id: string, label: string, package: string, note?: string, steps: list<array{title: string, language: string, code: string}>}>}>, test_event: array{title: string, description: string, language: string, code: string}}
     */
    public static function render(array $values): array
    {
        $data = self::data();
        $search = array_map(fn (string $name): string => '{{'.$name.'}}', array_keys($values));
        $replace = array_values($values);

        $groups = $data['groups'];
        foreach ($groups as &$group) {
            foreach ($group['snippets'] as &$snippet) {
                foreach ($snippet['steps'] as &$step) {
                    $step['code'] = str_replace($search, $replace, $step['code']);
                }
            }
        }
        unset($group, $snippet, $step);

        $testEvent = $data['test_event'];
        $testEvent['code'] = str_replace($search, $replace, $testEvent['code']);

        return ['groups' => $groups, 'test_event' => $testEvent];
    }

    /**
     * The README block, markers included, with the example values.
     */
    public static function readmeBlock(): string
    {
        $data = self::data();
        $rendered = self::render(array_map(fn (array $placeholder): string => $placeholder['readme'], $data['placeholders']));

        $lines = [
            self::README_START,
            '<!-- resources/data/sdk-snippets.json makes this block. To change it, edit the file and run: php scripts/sync-readme-snippets.php -->',
            '',
        ];

        foreach ($rendered['groups'] as $group) {
            $lines[] = '### '.$group['label'];
            $lines[] = '';
            $lines[] = $group['summary'];
            $lines[] = '';

            foreach ($group['snippets'] as $snippet) {
                $lines[] = '<details>';
                $lines[] = '<summary><b>'.$snippet['label'].'</b> (<code>'.$snippet['package'].'</code>)</summary>';
                $lines[] = '';
                if (isset($snippet['note'])) {
                    $lines[] = $snippet['note'];
                    $lines[] = '';
                }
                foreach ($snippet['steps'] as $number => $step) {
                    $lines[] = ($number + 1).'. '.$step['title'];
                    $lines[] = '';
                    $lines[] = '   ```'.$step['language'];
                    foreach (explode("\n", $step['code']) as $codeLine) {
                        $lines[] = $codeLine === '' ? '' : '   '.$codeLine;
                    }
                    $lines[] = '   ```';
                    $lines[] = '';
                }
                $lines[] = '</details>';
                $lines[] = '';
            }
        }

        $test = $rendered['test_event'];
        $lines[] = '### '.$test['title'];
        $lines[] = '';
        $lines[] = $test['description'];
        $lines[] = '';
        $lines[] = '```'.$test['language'];
        $lines[] = $test['code'];
        $lines[] = '```';
        $lines[] = self::README_END;

        return implode("\n", $lines);
    }
}

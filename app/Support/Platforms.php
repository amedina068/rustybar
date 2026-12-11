<?php

namespace App\Support;

/**
 * The platforms that a user can choose for a project. The platform is a
 * label. It selects the SDK snippets of the first-run page.
 */
final class Platforms
{
    public const ALL = [
        'laravel' => 'Laravel',
        'php' => 'PHP',
        'javascript' => 'JavaScript (browser)',
        'vue' => 'Vue',
        'react' => 'React',
        'node' => 'Node.js',
        'python' => 'Python',
        'other' => 'Other',
    ];

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
            array_keys(self::ALL),
            array_values(self::ALL),
        );
    }
}

<?php

namespace Tests\Feature\Contract;

use App\Support\EventPayload;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The shared fixtures of the event model. The Rust test
 * ingest/crates/ingest-core/tests/fixtures.rs reads the same files.
 */
class EventFixturesTest extends TestCase
{
    private const SCHEMA_ID = 'https://rustybar.dev/schemas/event-model.schema.json';

    private static function fixtures(string $folder): string
    {
        return dirname(__DIR__, 2)."/fixtures/{$folder}";
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function normalizedEvents(): array
    {
        $cases = [];

        foreach (glob(self::fixtures('events').'/*.json') as $path) {
            $cases[basename($path, '.json')] = [$path];
        }

        return $cases;
    }

    private function validator(): Validator
    {
        $validator = new Validator;
        $validator->resolver()->registerFile(self::SCHEMA_ID, base_path('docs/event-model.schema.json'));

        return $validator;
    }

    /**
     * @return list<string> The validation errors. An empty list means a valid event.
     */
    private function errors(string $json): array
    {
        $result = $this->validator()->validate(json_decode($json), self::SCHEMA_ID);

        if ($result->isValid()) {
            return [];
        }

        $errors = [];

        foreach ((new ErrorFormatter)->format($result->error(), true) as $pointer => $messages) {
            foreach ($messages as $message) {
                $errors[] = "{$pointer}: {$message}";
            }
        }

        return $errors;
    }

    public function test_there_are_at_least_eight_normalized_events(): void
    {
        $this->assertGreaterThanOrEqual(8, count(self::normalizedEvents()));
    }

    #[DataProvider('normalizedEvents')]
    public function test_each_fixture_matches_the_json_schema(string $path): void
    {
        $this->assertSame([], $this->errors((string) file_get_contents($path)));
    }

    #[DataProvider('normalizedEvents')]
    public function test_each_fixture_survives_the_payload_codec(string $path): void
    {
        $event = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($event, EventPayload::decode(EventPayload::encode($event)));
    }

    public function test_the_schema_refuses_an_unknown_level_and_an_unknown_key(): void
    {
        $event = json_decode((string) file_get_contents(self::fixtures('events').'/message-only.json'), true);

        $badLevel = array_replace($event, ['level' => 'critical']);
        $unknownKey = array_replace($event, ['title' => 'Not a field of the model']);
        $nullValue = array_replace($event, ['release' => null]);
        $noContent = array_diff_key($event, ['message' => true]);

        foreach (compact('badLevel', 'unknownKey', 'nullValue', 'noContent') as $case => $invalid) {
            $this->assertNotSame([], $this->errors((string) json_encode($invalid)), "The schema must refuse the case {$case}.");
        }
    }

    public function test_each_raw_fixture_names_an_existing_normalized_event(): void
    {
        $pairs = json_decode((string) file_get_contents(self::fixtures('raw').'/pairs.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertGreaterThanOrEqual(4, count($pairs['pairs']));

        foreach ($pairs['pairs'] as $pair) {
            $this->assertFileExists(self::fixtures('raw').'/'.$pair['raw']);
            $this->assertFileExists(self::fixtures('events').'/'.$pair['expected']);
            $this->assertContains($pair['endpoint'], ['envelope', 'store', 'item']);

            $expected = json_decode((string) file_get_contents(self::fixtures('events').'/'.$pair['expected']), true);
            $this->assertSame($pair['received_at'], $expected['received_at'], $pair['raw']);
            $this->assertSame($pair['endpoint'], $expected['source']['endpoint'], $pair['raw']);
        }
    }
}

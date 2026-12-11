<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Support\Instance\Projects;
use Illuminate\Console\Command;

/**
 * Lists the Sentry keys and the Rollbar tokens of one project, with the DSN
 * of each Sentry key.
 */
class ProjectKeysCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:project:keys
        {project : The id or slug of the project, or organization-slug/project-slug}
        {--json : Write one JSON object to stdout}';

    protected $description = 'List the Sentry keys and Rollbar tokens of a project';

    public function handle(): int
    {
        $project = Projects::find((string) $this->argument('project'));

        if (! $project) {
            return $this->failWith(self::EXIT_BAD_INPUT, 'project_not_found', "No project has the id or slug {$this->argument('project')}.", 'Run php artisan rustybar:project:list to find the project.');
        }

        $keys = Projects::keys($project);
        $data = [
            'project' => ['id' => $project->id, 'name' => $project->name, 'slug' => $project->slug],
            'rollbar' => Projects::rollbarUrls(),
            'keys' => $keys,
        ];

        if ($this->wantsJson()) {
            return $this->respond(self::EXIT_OK, $data);
        }

        $this->table(
            ['ID', 'Name', 'Kind', 'Active', 'Key', 'DSN'],
            array_map(fn (array $key): array => [
                $key['id'],
                $key['name'],
                $key['kind'].($key['scope'] ? " ({$key['scope']})" : ''),
                $key['is_active'] ? 'yes' : 'no',
                $key['public_key'],
                $key['dsn'] ?? '',
            ], $keys),
        );
        $this->line('  Rollbar endpoint (rollbar-php, rollbar-laravel, pyrollbar): '.$data['rollbar']['endpoint']);
        $this->line('  Rollbar endpoint (rollbar.js): '.$data['rollbar']['item_url']);

        return self::SUCCESS;
    }
}

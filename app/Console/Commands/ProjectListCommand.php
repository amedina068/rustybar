<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Models\Project;
use App\Support\Instance\Projects;
use Illuminate\Console\Command;

/**
 * Lists the projects of every organization, with the DSN and the Rollbar
 * token of each one.
 */
class ProjectListCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:project:list
        {--organization= : Show only the projects of the organization with this id or slug}
        {--json : Write one JSON object to stdout}';

    protected $description = 'List the projects with their DSN and Rollbar token';

    public function handle(): int
    {
        $query = Project::query()->with('organization')->orderBy('id');

        if (($reference = $this->option('organization')) !== null) {
            $organization = Projects::organization((string) $reference);

            if (! $organization) {
                return $this->failWith(self::EXIT_BAD_INPUT, 'organization_not_found', "No organization has the id or slug {$reference}.", 'Run php artisan rustybar:project:list without --organization to see the organizations.');
            }

            $query->where('organization_id', $organization->id);
        }

        $projects = $query->get()->map(fn (Project $project): array => Projects::describe($project))->values()->all();

        if ($this->wantsJson()) {
            return $this->respond(self::EXIT_OK, ['projects' => $projects]);
        }

        if ($projects === []) {
            $this->components->info('No project matches.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Project', 'Organization', 'Platform', 'Unresolved', 'DSN'],
            array_map(fn (array $project): array => [
                $project['id'],
                $project['slug'],
                $project['organization']['slug'] ?? '',
                $project['platform'] ?? '',
                $project['unresolved_issues'],
                $project['dsn'] ?? '',
            ], $projects),
        );

        return self::SUCCESS;
    }
}

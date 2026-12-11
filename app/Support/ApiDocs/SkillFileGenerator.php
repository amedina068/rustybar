<?php

namespace App\Support\ApiDocs;

use App\Mcp\Servers\RustybarServer;
use App\Support\Instance\McpConnect;

/**
 * Renders `skill.md`, an Agent Skill file that carries the MCP workflow.
 *
 * The body is RustybarServer::INSTRUCTIONS, the same string that the MCP
 * server sends as its instructions. This class adds the frontmatter of a
 * skill file, the connect lines and the tool list. It never repeats the
 * workflow, because two copies of a workflow drift apart.
 */
class SkillFileGenerator
{
    private const DESCRIPTION = 'Read and fix the errors that a self-hosted rustybar instance collects from the Sentry and Rollbar SDKs: '
        .'list the issues, read the stack trace, open the code at the failing line, and resolve the issue. '
        .'Use when the user asks about production errors, exceptions, crashes, regressions or a rustybar issue.';

    public function toMarkdown(string $site): string
    {
        $site = rtrim($site, '/');

        $out = [];
        $out[] = '---';
        $out[] = 'name: rustybar';
        $out[] = 'description: '.self::DESCRIPTION;
        $out[] = '---';
        $out[] = '';
        $out[] = '# rustybar';
        $out[] = '';
        $out[] = 'Connect: '.McpConnect::url($site).' (Streamable HTTP, Bearer token in '.McpConnect::TOKEN_ENV.').';
        $out[] = '';
        $out[] = '    '.McpConnect::claude($site);
        $out[] = '';
        $out[] = 'More: '.$site.'/llms.txt';
        $out[] = '';
        $out[] = RustybarServer::INSTRUCTIONS;
        $out[] = '';
        $out[] = '## Tools';
        $out[] = '';

        foreach (LlmsTxtGenerator::tools(RustybarServer::class) as $tool) {
            $out[] = sprintf('- `%s` (%s)', $tool['name'], $tool['ability']);
        }

        $out[] = '';

        return implode("\n", $out);
    }
}

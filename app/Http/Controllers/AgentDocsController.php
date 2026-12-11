<?php

namespace App\Http\Controllers;

use App\Support\ApiDocs\LlmsTxtGenerator;
use App\Support\ApiDocs\SkillFileGenerator;
use Illuminate\Http\Response;

/**
 * Machine-readable discovery for agents. Both files render on each request,
 * so they list the tools and the commands of this version.
 */
class AgentDocsController extends Controller
{
    public function llms(LlmsTxtGenerator $generator): Response
    {
        return response($generator->toText(url('/')), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function skill(SkillFileGenerator $generator): Response
    {
        return response($generator->toMarkdown(url('/')), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
        ]);
    }
}

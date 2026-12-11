<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Support\Instance\ApiTokens;
use App\Support\TokenAbilities;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('create-api-token')]
#[Title('Create an API token')]
#[Description('Creates a product API token for a user. The abilities are issues:read, issues:write, projects:read, projects:write and releases:read. The default is all of them. The token opens the /mcp server and the REST API for the projects of the user, never the admin server. The token expires in 90 days unless expires_in_days sets another value. The default user is the first owner. Without confirm: true, the tool returns a preview and creates nothing. With confirm: true, the response holds the token value one time.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class CreateApiTokenTool extends AdminTool
{
    public const DEFAULT_EXPIRY_DAYS = 90;

    public function handle(Request $request): Response
    {
        return $this->audited($request, function () use ($request): Response {
            $input = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'user_email' => ['nullable', 'string', 'max:255'],
                'abilities' => ['nullable', 'array'],
                // Product abilities only. An instance_admin token comes from the CLI.
                'abilities.*' => ['string', Rule::in(TokenAbilities::PRODUCT)],
                'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
                'confirm' => ['nullable', 'boolean'],
            ]);

            $user = self::userOrOwner($input['user_email'] ?? null);

            if (! $user) {
                return self::userNotFound($input['user_email'] ?? null);
            }

            $expiresAt = CarbonImmutable::now()->addDays((int) ($input['expires_in_days'] ?? self::DEFAULT_EXPIRY_DAYS));
            $abilities = $input['abilities'] ?? TokenAbilities::PRODUCT;

            if ($preview = $this->preview($request, [
                'action' => 'create',
                'name' => $input['name'],
                'user' => ['id' => $user->id, 'email' => $user->email],
                'abilities' => array_values($abilities),
                'expires_at' => $expiresAt->toIso8601String(),
            ])) {
                return $preview;
            }

            try {
                $token = ApiTokens::create($user, $input['name'], $abilities, $expiresAt);
            } catch (InvalidArgumentException $exception) {
                return self::error('invalid_token_request', $exception->getMessage(), 'Correct the arguments and call the tool again.');
            }

            return self::ok(['token' => ApiTokens::describe($token->accessToken) + ['value' => $token->plainTextToken]]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The name of the token.')->required(),
            'user_email' => $schema->string()->description('The user who owns the token. The default is the first owner.'),
            'abilities' => $schema->array()->items($schema->string()->enum(TokenAbilities::PRODUCT))->description('The product abilities. The default is all of them. A write ability also gets its read ability.'),
            'expires_in_days' => $schema->integer()->description('Days until the token expires, from 1 to 3650. The default is 90.'),
            'confirm' => $schema->boolean()->description('Set to true after the human approved the preview.'),
        ];
    }
}

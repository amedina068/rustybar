<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Mcp\Admin\RedactsSecrets;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Name('send-test-email')]
#[Title('Send a test email')]
#[Description('Sends one test email through the mailer of this instance (MAIL_MAILER), the same mailer as the email alerts, the invitations and the password reset emails. The default recipient is the first owner. When the mailer is log or array, the email does not leave the server: the response has a note with the fix. When the mailer fails, the response has the redacted error.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(true)]
class SendTestEmailTool extends AdminTool
{
    use RedactsSecrets;

    public function handle(Request $request): Response
    {
        return $this->audited($request, function () use ($request): Response {
            $input = $request->validate(['to' => ['nullable', 'email', 'max:255']]);

            $to = $input['to'] ?? self::userOrOwner(null)?->email;

            if (! $to) {
                return self::userNotFound(null);
            }

            $mailer = (string) config('mail.default');

            try {
                Mail::raw(
                    'This is a test email from rustybar at '.config('app.url').'. The mailer of this instance works.',
                    fn (Message $message) => $message->to($to)->subject('rustybar test email'),
                );
            } catch (Throwable $exception) {
                return self::error('mail_send_failed', 'The mailer did not send the email: '.$this->redact(class_basename($exception).': '.(strtok($exception->getMessage(), "\n") ?: '')), 'Make sure that MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD and MAIL_FROM_ADDRESS are correct. Then call this tool again.', ['to' => $to, 'mailer' => $mailer]);
            }

            return self::ok([
                'sent' => true,
                'to' => $to,
                'from' => config('mail.from.address'),
                'mailer' => $mailer,
                'note' => in_array($mailer, ['log', 'array'], true)
                    ? "The mailer is {$mailer}, so the email did not leave this server. Set MAIL_MAILER=smtp with the MAIL_* variables to send real email."
                    : null,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'to' => $schema->string()->description('The address. The default is the email of the first owner.'),
        ];
    }
}

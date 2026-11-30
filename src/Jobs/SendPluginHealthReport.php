<?php

namespace StructureManager\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use StructureManager\Services\PluginHealth;
use StructureManager\Services\WebhookDeliveryService;
use StructureManager\Services\WebhookDispatcher;

/**
 * Sends the plugin.health list to whichever webhooks the operator bound to
 * that category.
 *
 * Nothing is sent unless the list has changed since last time, or a week has
 * passed and something is still outstanding. That is deduplication, not
 * suppression: a finding is never dropped, it is just not repeated daily.
 *
 * Bindings are asked for before anything else happens, so an install that has
 * not bound the category costs a couple of queries and writes no telemetry.
 */
class SendPluginHealthReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** One embed to a handful of webhooks. Well under the 960s retry_after. */
    public $timeout = 60;

    /** A missed health report is picked up by the next scheduled run. */
    public $tries = 1;

    public $backoff = [60];

    /** Set by the command's --force flag, for an operator testing the wiring. */
    protected bool $force;

    public function __construct(bool $force = false)
    {
        $this->force = $force;
    }

    public function handle(PluginHealth $health): void
    {
        try {
            $findings = $health->findings();

            if (! $this->force && ! $health->shouldSend($findings)) {
                Log::debug('[Structure Manager] Plugin health: nothing new to report.');

                return;
            }

            // Category scope is the whole install, not one corporation, so the
            // binding lookup is deliberately unscoped.
            $bindings = WebhookDispatcher::resolveBindings('plugin', 'health', null);

            if ($bindings === []) {
                // Either the category is switched off or nobody bound it. The
                // Structure Board still shows the configuration half to admins,
                // so the findings are not lost, and the fingerprint is left
                // alone so the first real send still reports everything.
                Log::debug('[Structure Manager] Plugin health: no webhook bound to plugin.health, nothing sent.');

                return;
            }

            $payload = $this->buildPayload($findings);
            $sentToAnyone = false;

            foreach ($bindings as $binding) {
                // formatMention returns a positional pair, not a keyed array.
                [$mentionContent, $allowedMentions] = WebhookDispatcher::formatMention($binding['role_mention'] ?? null);
                $body = $payload;

                if ($mentionContent !== '') {
                    $body['content'] = $mentionContent;
                    $body['allowed_mentions'] = $allowedMentions;
                }

                $ok = WebhookDeliveryService::sendByUrl(
                    $binding['webhook_url'],
                    $body,
                    'plugin.health',
                    count($findings) . ' finding(s)'
                );

                $sentToAnyone = $sentToAnyone || $ok;
            }

            if ($sentToAnyone) {
                $health->recordSent($findings);
                Log::info('[Structure Manager] Plugin health: reported ' . count($findings) . ' finding(s).');
            } else {
                // Every webhook refused it. Leaving the fingerprint alone means
                // the next run tries again rather than treating this as told.
                Log::warning('[Structure Manager] Plugin health: no webhook accepted the report.');
            }
        } catch (\Throwable $e) {
            Log::error('[Structure Manager] Plugin health report failed: ' . $e->getMessage());
        }
    }

    /**
     * One embed, one field per finding. An empty list is the all-clear, which
     * only goes out when something was outstanding before.
     *
     * @param array<int, array<string, string>> $findings
     */
    private function buildPayload(array $findings): array
    {
        if ($findings === []) {
            return [
                'embeds' => [[
                    'title'       => '✅ Structure Manager: nothing outstanding',
                    'description' => 'Everything this plugin was waiting on has been dealt with.',
                    'color'       => 0x2ECC71,
                    'footer'      => ['text' => 'plugin.health'],
                    'timestamp'   => Carbon::now()->toIso8601String(),
                ]],
            ];
        }

        $needsConfig = array_filter($findings, fn ($f) => ($f['severity'] ?? '') === PluginHealth::SEVERITY_CONFIG);

        $fields = [];
        foreach (array_slice($findings, 0, 10) as $finding) {
            $prefix = ($finding['severity'] ?? '') === PluginHealth::SEVERITY_CONFIG ? '⚙️' : '⚠️';
            $value = (string) ($finding['detail'] ?? '');

            if (! empty($finding['action'])) {
                $value .= "\n**Where:** " . $finding['action'];
            }

            $fields[] = [
                'name'   => $prefix . ' ' . ($finding['title'] ?? 'Finding'),
                'value'  => mb_substr($value, 0, 1024),
                'inline' => false,
            ];
        }

        return [
            'embeds' => [[
                'title'       => '🩺 Structure Manager health: ' . count($findings) . ' '
                                 . (count($findings) === 1 ? 'thing' : 'things') . ' to look at',
                'description' => $needsConfig !== []
                    ? 'Something here is waiting on an admin decision.'
                    : 'Nothing here is urgent, but these are not doing what you would expect.',
                'color'       => $needsConfig !== [] ? 0xE0A800 : 0x667EEA,
                'fields'      => $fields,
                'footer'      => ['text' => 'plugin.health'],
                'timestamp'   => Carbon::now()->toIso8601String(),
            ]],
        ];
    }
}

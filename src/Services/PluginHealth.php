<?php

namespace StructureManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use StructureManager\Models\StructureManagerSettings;

/**
 * What this install still needs from its operator, and what is wrong with it.
 *
 * One list, two surfaces. The Structure Board shows the configuration half to
 * admins, and the plugin.health notification category carries the whole list
 * to Discord. They read from here rather than each holding their own idea of
 * "needs attention", because two definitions of that drift within a release
 * or two.
 *
 * Deliberately NOT a wrapper around the Diagnostics page. Diagnostics is a
 * deep read-only report somebody opens on purpose; this is the short list
 * worth interrupting someone about. A check belongs here only if an operator
 * would want to be told without being asked.
 *
 * Sending is deduplicated by state, not suppressed: the list goes out when it
 * changes, and again weekly while anything is still outstanding. There is no
 * mute, no snooze and no acknowledge anywhere in it, because a finding that
 * can be waved away stops being a finding.
 */
class PluginHealth
{
    /** Fingerprint of the findings as last sent. */
    public const STATE_KEY = 'plugin_health_last_fingerprint';

    /** When the list last went out. */
    public const SENT_KEY = 'plugin_health_last_sent_at';

    /** Days before an unchanged, still-outstanding list is sent again. */
    public const NUDGE_DAYS = 7;

    public const SEVERITY_CONFIG = 'config';
    public const SEVERITY_WARN   = 'warn';

    protected SensitiveTimerPolicy $sensitivity;

    public function __construct(SensitiveTimerPolicy $sensitivity)
    {
        $this->sensitivity = $sensitivity;
    }

    /**
     * Everything worth telling an operator, worst first.
     *
     * Each finding is ['key', 'severity', 'title', 'detail', 'action'].
     * 'key' is stable, because it is what the fingerprint is built from: a
     * finding whose wording is improved must not look like a new problem.
     *
     * @return array<int, array<string, string>>
     */
    public function findings(): array
    {
        $findings = array_merge(
            $this->configurationFindings(),
            $this->deliveryFindings()
        );

        usort($findings, function ($a, $b) {
            $order = [self::SEVERITY_CONFIG => 0, self::SEVERITY_WARN => 1];

            return ($order[$a['severity']] ?? 9) <=> ($order[$b['severity']] ?? 9);
        });

        return $findings;
    }

    /**
     * The half the Structure Board shows: decisions waiting on an admin,
     * rather than things that have gone wrong.
     *
     * @return array<int, array<string, string>>
     */
    public function configurationFindings(): array
    {
        $findings = [];

        if (! $this->sensitivity->isConfigured()) {
            $findings[] = [
                'key'      => 'sensitive_events_unset',
                'severity' => self::SEVERITY_CONFIG,
                'title'    => 'Choose which events are sensitive',
                'detail'   => 'Nothing on the Structure Board is treated as opsec-sensitive until you decide, '
                              . 'so every event shows to anyone who can see the board. Corporations differ on this, '
                              . 'so the plugin asks rather than guessing. Saving an empty list is a valid answer.',
                'action'   => 'Settings, Structure Board',
            ];
        }

        return $findings;
    }

    /**
     * Alerts that cannot reach anybody. An enabled category bound to nothing
     * is the quietest failure this plugin has: everything looks configured
     * and no message is ever sent.
     *
     * @return array<int, array<string, string>>
     */
    public function deliveryFindings(): array
    {
        $findings = [];

        if (! Schema::hasTable('structure_manager_notification_categories')
            || ! Schema::hasTable('structure_manager_webhooks')) {
            return $findings;
        }

        try {
            $webhookCount = DB::table('structure_manager_webhooks')->count();

            if ($webhookCount === 0) {
                $findings[] = [
                    'key'      => 'no_webhooks',
                    'severity' => self::SEVERITY_WARN,
                    'title'    => 'No webhook is configured',
                    'detail'   => 'Nothing this plugin detects can reach Discord until a webhook exists. '
                                  . 'Fuel tracking, the Structure Board and the Economics page all work regardless.',
                    'action'   => 'Settings, Webhook Configuration',
                ];

                // With no webhook at all, every category is unbound. Saying so
                // once is useful; saying it per category is noise.
                return $findings;
            }

            $firingNowhere = $this->enabledCategoriesWithNoLiveBinding();

            if ($firingNowhere !== []) {
                $named = array_slice($firingNowhere, 0, 6);
                $detail = 'These are switched on but bound to no active webhook, so they are detected and then '
                          . 'go nowhere: ' . implode(', ', $named);

                if (count($firingNowhere) > count($named)) {
                    $detail .= ', and ' . (count($firingNowhere) - count($named)) . ' more';
                }

                $findings[] = [
                    'key'      => 'categories_firing_nowhere',
                    'severity' => self::SEVERITY_WARN,
                    'title'    => count($firingNowhere) . ' notification '
                                  . (count($firingNowhere) === 1 ? 'category reaches' : 'categories reach')
                                  . ' nobody',
                    'detail'   => $detail . '.',
                    'action'   => 'Settings, Notifications',
                ];
            }

            if (! class_exists('\ManagerCore\Services\EventBus')) {
                $preTimer = $this->enabledPreTimerCategories();

                if ($preTimer !== []) {
                    $findings[] = [
                        'key'      => 'pre_timer_needs_manager_core',
                        'severity' => self::SEVERITY_WARN,
                        'title'    => 'Pre-timer reminders cannot fire without Manager Core',
                        'detail'   => 'The reminders ride Manager Core\'s event bus, and it is not installed, so '
                                      . count($preTimer) . ' switched-on '
                                      . (count($preTimer) === 1 ? 'category' : 'categories')
                                      . ' can never send: ' . implode(', ', $preTimer) . '. Every other alert is '
                                      . 'unaffected.',
                        'action'   => 'Install Manager Core, or switch those categories off',
                    ];
                }
            }
        } catch (\Throwable $e) {
            // A health check must never be the thing that breaks a page or a
            // scheduled run. An unreadable table reports nothing.
            return $findings;
        }

        return $findings;
    }

    /**
     * A stable fingerprint of a finding set, built from the keys alone, so
     * rewording a message does not read as a new problem.
     *
     * @param array<int, array<string, string>> $findings
     */
    public function fingerprint(array $findings): string
    {
        $keys = array_map(fn ($f) => (string) ($f['key'] ?? ''), $findings);
        sort($keys);

        return $keys === [] ? 'clear' : md5(implode('|', $keys));
    }

    /**
     * Whether the list is worth sending now: when it has changed since the
     * last send, or when it is unchanged, not empty, and the weekly nudge is
     * due. "Everything is clear" is sent once, as the all-clear, and then
     * never nudged.
     *
     * @param array<int, array<string, string>> $findings
     */
    public function shouldSend(array $findings, ?Carbon $now = null): bool
    {
        $now = $now ?? Carbon::now();
        $fingerprint = $this->fingerprint($findings);
        $lastFingerprint = (string) StructureManagerSettings::get(self::STATE_KEY, '');

        if ($lastFingerprint === '') {
            // Never sent. An install with nothing wrong stays quiet rather
            // than opening with an all-clear nobody asked for.
            return $findings !== [];
        }

        if ($lastFingerprint !== $fingerprint) {
            return true;
        }

        if ($findings === []) {
            return false;
        }

        $lastSent = StructureManagerSettings::get(self::SENT_KEY, null);

        if (empty($lastSent)) {
            return true;
        }

        try {
            // lte($now), not isPast(): isPast() takes no argument and would
            // compare against the real clock, which makes this untestable.
            return Carbon::parse($lastSent)->addDays(self::NUDGE_DAYS)->lte($now);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Remember what went out, so the next run can tell a change from a repeat.
     *
     * @param array<int, array<string, string>> $findings
     */
    public function recordSent(array $findings, ?Carbon $now = null): void
    {
        $now = $now ?? Carbon::now();

        StructureManagerSettings::set(self::STATE_KEY, $this->fingerprint($findings), 'string', 'plugin_health');
        StructureManagerSettings::set(self::SENT_KEY, $now->toDateTimeString(), 'string', 'plugin_health');
        StructureManagerSettings::clearCache();
    }

    /**
     * Enabled categories with no binding that would actually deliver. A
     * binding row that exists but is switched off counts as no binding,
     * which is the trap: the matrix shows a webhook against the category and
     * nothing is sent.
     *
     * @return array<int, string>
     */
    private function enabledCategoriesWithNoLiveBinding(): array
    {
        if (! Schema::hasTable('structure_manager_category_webhook')) {
            return [];
        }

        $live = DB::table('structure_manager_category_webhook as cw')
            ->join('structure_manager_webhooks as w', 'w.id', '=', 'cw.webhook_id')
            ->where('cw.enabled', true)
            ->distinct()
            ->pluck('cw.category_id')
            ->all();

        return DB::table('structure_manager_notification_categories')
            ->where('enabled', true)
            ->when($live !== [], fn ($q) => $q->whereNotIn('id', $live))
            ->orderBy('sort_order')
            ->pluck('display_name')
            ->map(fn ($name) => (string) $name)
            ->all();
    }

    /**
     * Enabled pre-timer reminder categories, by display name.
     *
     * @return array<int, string>
     */
    private function enabledPreTimerCategories(): array
    {
        return DB::table('structure_manager_notification_categories')
            ->where('enabled', true)
            ->where('category_key', 'like', 'pre_timer_%')
            ->orderBy('sort_order')
            ->pluck('display_name')
            ->map(fn ($name) => (string) $name)
            ->all();
    }
}

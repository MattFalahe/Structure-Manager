<?php

namespace StructureManager\Services\Ecosystem;

use StructureManager\Services\DiscordRoleResolver;

/**
 * Which of the plugins Structure Manager works with are on this server, and
 * what that leaves the features that need them. Help shows it, so an operator
 * sees what is missing before wondering why a feature is.
 *
 * Each plugin is found the way the feature that needs it finds it, so Help
 * never says a feature works when it does not.
 */
final class PluginStatus
{
    public const CRUCIAL = 'crucial';
    public const OPTIONAL = 'optional';

    /** The plugin that links the others. */
    public const HUB = 'manager-core';

    /**
     * Whether the hub's topic list is as new as this release's events. The
     * events go out on an older Manager Core too, but this release is tested
     * against the first one that names them all.
     */
    public const HUB_EVENTS = 'manager-core-events';

    /** The first Manager Core that names every event this release sends. */
    public const HUB_EVENTS_FROM = '1.2.2';

    /** The newest topic, which only that Manager Core names. */
    private const HUB_EVENTS_MARKER = 'structure.alert.transferred';

    /**
     * The plugins Help lists. Crucial: full functionality needs it. Optional:
     * a feature needs it. ready is false while Structure Manager does not
     * connect to it yet. via names the plugin it is reached through, which then
     * has to be there too.
     */
    public const PLUGINS = [
        'manager-core' => ['name' => 'Manager Core', 'role' => self::CRUCIAL, 'ready' => true, 'via' => null],
        'mining-manager' => ['name' => 'Mining Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core'],
        'seat-broadcast' => ['name' => 'SeAT Broadcast', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
        'hr-manager' => ['name' => 'HR Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core'],
        'buyback-manager' => ['name' => 'Buyback Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
        'seat-connector' => ['name' => 'SeAT Connector', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
    ];

    /**
     * Features that need another plugin. A group is met by any one plugin in
     * it. Where only some releases of a plugin use a feature, the feature goes
     * by the code that uses it rather than by the plugin being installed.
     * SeAT Broadcast's role list and Warlof's older Discord connector feed the
     * role picker, so they count there without being listed on their own.
     */
    public const FEATURES = [
        'fast-alerts' => [['role' => self::CRUCIAL, 'any' => ['manager-core']]],
        'pre-timer' => [['role' => self::CRUCIAL, 'any' => ['manager-core']]],
        'fuel-economics' => [['role' => self::CRUCIAL, 'any' => ['manager-core']]],
        'mining-alerts' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['mining-manager']],
        ],
        'mining-transfers' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['mining-manager-transfers']],
        ],
        'mining-fuel' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['mining-manager-fuel']],
        ],
        'broadcast-timers' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['seat-broadcast']],
        ],
        'broadcast-permissions' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['seat-broadcast-permissions']],
        ],
        'hr-compliance' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['hr-manager']],
        ],
        'buyback-appraise' => [['role' => self::OPTIONAL, 'any' => ['buyback-manager']]],
        'role-names' => [['role' => self::OPTIONAL, 'any' => ['seat-broadcast-roles', 'seat-connector', 'warlof-discord']]],
    ];

    private const UNLISTED_NAMES = [
        'mining-manager-transfers' => 'Mining Manager 3.0.2 or newer',
        'mining-manager-fuel' => 'Mining Manager 2.0.5 or newer',
        'seat-broadcast-permissions' => 'SeAT Broadcast 2.0.2 or newer',
        'seat-broadcast-roles' => 'SeAT Broadcast',
        'warlof-discord' => 'Warlof Discord',
    ];

    public static function forHelp(): array
    {
        return self::resolve(self::detect());
    }

    /** @return array<string, bool> by plugin */
    public static function detect(): array
    {
        // The role picker finds its sources by their tables, so these do too.
        try {
            $providers = DiscordRoleResolver::detectAvailableProviders();
        } catch (\Throwable $e) {
            $providers = [];
        }

        $managerCore = class_exists(\ManagerCore\ManagerCore::class);

        return [
            'manager-core' => $managerCore,
            'manager-core-events' => $managerCore
                && class_exists(\ManagerCore\Topics::class)
                && method_exists(\ManagerCore\Topics::class, 'describe')
                && \ManagerCore\Topics::describe(self::HUB_EVENTS_MARKER) !== null,
            // Mining Manager and HR Manager reach Structure Manager through
            // Manager Core, where Structure Manager cannot see who listens or
            // asks, so the release-bound features go by the class that does.
            'mining-manager' => class_exists('MiningManager\\MiningManagerServiceProvider'),
            'mining-manager-transfers' => class_exists('MiningManager\\Services\\Structure\\StructureTransfers'),
            'mining-manager-fuel' => class_exists('MiningManager\\Services\\Moon\\MoonIncomeEstimate'),
            'seat-broadcast' => class_exists('DiscordPings\\DiscordPingsServiceProvider'),
            'seat-broadcast-permissions' => method_exists('DiscordPings\\Models\\TacticalEvent', 'passesPublisherGate'),
            'seat-broadcast-roles' => in_array(DiscordRoleResolver::PROVIDER_DISCORD_ROLES_TABLE, $providers, true),
            'hr-manager' => class_exists('HrManager\\HrManagerServiceProvider'),
            // The Appraise button looks for the route, so this does too.
            'buyback-manager' => \Illuminate\Support\Facades\Route::has('buyback.appraisal.create'),
            'seat-connector' => in_array(DiscordRoleResolver::PROVIDER_SEAT_CONNECTOR, $providers, true),
            'warlof-discord' => in_array(DiscordRoleResolver::PROVIDER_WARLOF_DISCORD, $providers, true),
        ];
    }

    /**
     * What Help shows for what is installed.
     *
     * @param array<string, bool> $installed by plugin
     */
    public static function resolve(array $installed, array $plugins = self::PLUGINS, array $features = self::FEATURES): array
    {
        $rows = [];
        foreach ($plugins as $key => $plugin) {
            $rows[$key] = $plugin + [
                'installed' => $installed[$key] ?? false,
                'badges' => self::badges($key, $plugins, $features, $installed),
            ];
        }

        $states = [];
        foreach ($features as $key => $needs) {
            $states[$key] = self::feature($needs, $plugins, $installed);
        }

        return [
            'hub' => isset($plugins[self::HUB]) ? self::hub($plugins[self::HUB], $installed[self::HUB] ?? false, self::hubEvents($installed)) : null,
            'plugins' => $rows,
            'features' => $states,
        ];
    }

    /**
     * The Manager Core box stays red until this plugin connects and Manager
     * Core is there, and is yellow while that Manager Core is older than this
     * release is tested against.
     */
    private static function hub(array $plugin, bool $installed, bool $events): array
    {
        if (!$plugin['ready']) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'coming_soon' => true, 'installed' => $installed, 'events' => false];
        }
        if (!$installed) {
            return ['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false, 'events' => false];
        }

        return $events
            ? ['state' => 'on', 'banner' => null, 'coming_soon' => false, 'installed' => true, 'events' => true]
            : ['state' => 'yellow', 'banner' => self::updateLabel(), 'coming_soon' => false, 'installed' => true, 'events' => false];
    }

    private static function hubEvents(array $installed): bool
    {
        return ($installed[self::HUB] ?? false) && ($installed[self::HUB_EVENTS] ?? true);
    }

    private static function updateLabel(): string
    {
        return 'Update to ' . self::HUB_EVENTS_FROM;
    }

    /**
     * Red while a crucial plugin the feature needs is missing or not connected
     * yet, yellow while only an optional one is missing.
     */
    private static function feature(array $needs, array $plugins, array $installed): array
    {
        $missing = [self::CRUCIAL => [], self::OPTIONAL => []];
        $using = [];
        $comingSoon = false;

        foreach ($needs as $group) {
            $ready = array_filter($group['any'], fn (string $key) => $plugins[$key]['ready'] ?? true);
            if ($ready === []) {
                $comingSoon = true;
                continue;
            }

            $found = array_values(array_filter($ready, fn (string $key) => $installed[$key] ?? false));
            if ($found !== []) {
                $using[] = self::name($found[0], $plugins);
                continue;
            }

            $missing[$group['role']][] = implode(' or ', array_map(fn (string $key) => self::name($key, $plugins), $ready));
        }

        $needed = implode(' and ', array_merge($missing[self::CRUCIAL], $missing[self::OPTIONAL]));
        $using = implode(' and ', $using);

        if ($comingSoon) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::CRUCIAL] !== []) {
            return ['state' => 'red', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::OPTIONAL] !== []) {
            return ['state' => 'yellow', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }

        return ['state' => 'on', 'banner' => null, 'needs' => '', 'using' => $using];
    }

    /**
     * The badges on a plugin's row. A missing crucial plugin pulses and is
     * recommended. A missing optional one is yellow, or grey when another
     * plugin already does its job, since nothing is lost without it. One
     * installed but cut off from the plugin it is reached through says which,
     * and a Manager Core older than this release is tested against says what
     * to update to.
     */
    private static function badges(string $key, array $plugins, array $features, array $installed): array
    {
        $plugin = $plugins[$key];
        $has = $installed[$key] ?? false;

        if (!$plugin['ready']) {
            return [
                self::badge('Coming soon', 'danger', true),
                $has ? self::badge('Installed', 'success') : self::badge('Not installed', 'secondary'),
            ];
        }

        if (!$has) {
            if ($plugin['role'] === self::CRUCIAL) {
                return [self::badge('Not installed', 'danger', true), self::badge('Recommended', 'info')];
            }

            return [self::badge('Not installed', self::covered($key, $plugins, $features, $installed) ? 'secondary' : 'warning')];
        }

        $via = $plugin['via'];
        if ($via !== null && !($installed[$via] ?? false)) {
            return [self::badge('Installed', 'success'), self::badge('Needs ' . self::name($via, $plugins), 'danger')];
        }

        if ($key === self::HUB && !self::hubEvents($installed)) {
            return [self::badge('Installed', 'success'), self::badge(self::updateLabel(), 'warning')];
        }

        return [self::badge('Installed', 'success')];
    }

    /** Whether every feature this plugin could serve is already served by another one. */
    private static function covered(string $key, array $plugins, array $features, array $installed): bool
    {
        $serves = false;
        foreach ($features as $needs) {
            foreach ($needs as $group) {
                if (!in_array($key, $group['any'], true)) {
                    continue;
                }
                $serves = true;
                $others = array_filter(
                    $group['any'],
                    fn (string $other) => $other !== $key && ($plugins[$other]['ready'] ?? true) && ($installed[$other] ?? false)
                );
                if ($others === []) {
                    return false;
                }
            }
        }

        return $serves;
    }

    private static function badge(string $label, string $tone, bool $pulse = false): array
    {
        return ['label' => $label, 'tone' => $tone, 'pulse' => $pulse];
    }

    private static function name(string $key, array $plugins): string
    {
        return $plugins[$key]['name'] ?? self::UNLISTED_NAMES[$key] ?? $key;
    }
}

<?php

namespace StructureManager\Services;

use StructureManager\Models\StructureManagerSettings;
use StructureManager\Models\Timer;

/**
 * Which board events this corporation treats as opsec-sensitive.
 *
 * There is no right answer to this. A wormhole group and a sov-holding
 * alliance disagree about whether "a structure is anchoring" is a secret at
 * all, so the plugin offers the choice and ships a recommendation rather
 * than a verdict.
 *
 * The setting is deliberately three-state out of one key:
 *   - row absent      nobody has decided yet, so nothing is sensitive and
 *                     the board behaves as it did before 2.0.5
 *   - row present []  an admin decided nothing here is sensitive
 *   - row present [.] an admin picked these
 *
 * The middle case is why the picker writes a row even when every box is
 * clear: it is how an admin says "I have thought about it", and it is what
 * takes the banner off the Structure Board.
 */
class SensitiveTimerPolicy
{
    public const SETTING_KEY = 'command_board_sensitive_event_types';

    /**
     * Where the picker starts an admin off. The anchoring and unanchoring
     * lifecycle, because those events say what we are doing rather than what
     * is being done to us, and because the anchoring window is when a new
     * structure is cheapest to kill.
     *
     * A recommendation, not a policy. Nothing reads this except the picker.
     */
    public const RECOMMENDED = [
        'anchor_start',
        'anchoring',
        'core_awaiting',
        'onlining',
        'anchor_complete',
        'unanchor_start',
        'unanchor_complete',
    ];

    /**
     * What each event tells someone who sees it. This is the thing an admin
     * is actually judging, so the picker leads with it rather than with the
     * event's name.
     */
    public const REVEALS = [
        // fuel
        'fuel_warning'          => 'When a structure will run dry, which is when it is easiest to take.',
        'fuel_critical'         => 'That a structure is nearly out of fuel and nobody has hauled yet.',
        'fuel_final'            => 'That a structure is about to drop out of power on its own.',
        'reagents_low'          => 'That a cyno jammer or beacon is about to stop working.',
        // tactical
        'under_attack'          => 'That it is being shot right now. Whoever is shooting already knows.',
        'reinforce_shield'      => 'When the next fight is. The attacker set the timer, so they have it too.',
        'reinforce_armor'       => 'When the next fight is. The attacker set the timer, so they have it too.',
        'reinforce_hull'        => 'When the final fight is. The attacker set the timer, so they have it too.',
        'destroyed'             => 'That it is gone, which is public on zKillboard within minutes anyway.',
        'hostile_op'            => 'Whatever an FC typed into a manual op, so it can name a target or a plan.',
        'defense_op'            => 'Whatever an FC typed into a manual op, so it can name what you are defending.',
        // lifecycle
        'anchor_start'          => 'That a new structure is going up, and where.',
        'anchoring'             => 'That a new structure is in its anchoring window, when it is cheapest to kill.',
        'core_awaiting'         => 'That a structure is up with no Quantum Core, so it cannot defend itself yet.',
        'onlining'              => 'That a core is in and a new structure is about to be usable.',
        'anchor_complete'       => 'Where you have just finished putting a structure up.',
        'unanchor_start'        => 'That you are pulling a structure out, and when it will be gone.',
        'unanchor_complete'     => 'That a structure has left, so the space is no longer held.',
        'ownership_transferred' => 'That a structure changed hands, which can give away a deal or a retreat.',
        // sov
        'sov_reinforced'        => 'That your sovereignty will be contested at a time already on the clock.',
        'command_node_spawned'  => 'That a campaign has begun in a system you hold.',
        'entosis_in_progress'   => 'That someone is entosising right now. They know; your line members may not.',
    ];

    /** Group headings for the picker, in the order it shows them. */
    public const GROUP_LABELS = [
        'lifecycle' => 'Deployment and removal',
        'sov'       => 'Sovereignty',
        'tactical'  => 'Attacks and manual ops',
        'fuel'      => 'Fuel and reagents',
    ];

    /**
     * Has an admin made a decision yet? False only when the row has never
     * been written, which is every install upgrading into 2.0.5.
     */
    public function isConfigured(): bool
    {
        return $this->stored() !== null;
    }

    /**
     * The event types to treat as sensitive. Empty while nobody has decided,
     * which is what keeps the upgrade invisible.
     *
     * @return array<int, string>
     */
    public function types(): array
    {
        $stored = $this->stored();

        if ($stored === null) {
            return [];
        }

        // Only types the plugin still knows about. A type retired in a later
        // release must not keep gating rows by a name nothing produces.
        return array_values(array_intersect($stored, array_keys(Timer::EVENT_GROUPS)));
    }

    public function isSensitive(?string $eventType): bool
    {
        if ($eventType === null) {
            return false;
        }

        return in_array($eventType, $this->types(), true);
    }

    /**
     * Save a decision. An empty list is a decision too, so the row is
     * written either way.
     *
     * @param array<int, string> $eventTypes
     */
    public function save(array $eventTypes): void
    {
        $clean = array_values(array_unique(array_intersect(
            array_map(fn ($type) => is_string($type) ? trim($type) : '', $eventTypes),
            array_keys(Timer::EVENT_GROUPS)
        )));

        StructureManagerSettings::set(
            self::SETTING_KEY,
            json_encode($clean),
            'string',
            'command_board'
        );
    }

    /**
     * Every choosable event, grouped the way the picker shows it. Driven off
     * Timer::EVENT_GROUPS so a new event type cannot be added without
     * appearing here.
     *
     * @return array<string, array<int, array{type: string, label: string, reveals: string, sensitive: bool}>>
     */
    public function catalogue(): array
    {
        $chosen   = $this->types();
        $fallback = $this->isConfigured() ? $chosen : self::RECOMMENDED;

        $grouped = [];
        foreach (array_keys(self::GROUP_LABELS) as $group) {
            foreach (Timer::EVENT_GROUPS as $type => $typeGroup) {
                if ($typeGroup !== $group) {
                    continue;
                }

                $grouped[$group][] = [
                    'type'      => $type,
                    'label'     => Timer::EVENT_LABELS[$type] ?? ucwords(str_replace('_', ' ', $type)),
                    'reveals'   => self::REVEALS[$type] ?? '',
                    'sensitive' => in_array($type, $fallback, true),
                ];
            }
        }

        return $grouped;
    }

    /**
     * The raw stored list, or null when the row has never been written.
     *
     * @return array<int, string>|null
     */
    private function stored(): ?array
    {
        try {
            $raw = StructureManagerSettings::get(self::SETTING_KEY, null);
        } catch (\Throwable $e) {
            // Settings unreadable. Treat it as undecided rather than inventing
            // a policy: an empty list changes nothing for anyone.
            return null;
        }

        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}

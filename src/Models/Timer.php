<?php

namespace StructureManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use StructureManager\Services\SensitiveTimerPolicy;

/**
 * A Structure Board timer row.
 *
 * See migration 000023 for schema details + visibility model explanation.
 *
 * Category groups (derived from event_type, used by client-side filter):
 *   - 'fuel'      — fuel_warning, fuel_critical, fuel_final, reagents_low
 *   - 'tactical'  — reinforce_*, hostile_op, defense_op
 *   - 'lifecycle' — anchor_*, anchoring, core_awaiting, onlining,
 *                   unanchor_*, ownership_transferred
 *   - 'sov'       — sov_reinforced (node decloak countdown),
 *                   command_node_spawned (campaign event begins),
 *                   entosis_in_progress (live entosis attack now)
 */
class Timer extends Model
{
    protected $table = 'structure_manager_timers';

    protected $fillable = [
        'source',
        'event_type',
        'severity',
        'structure_id',
        'structure_name',
        'structure_type',
        'structure_type_id',
        'system_id',
        'system_name',
        'system_security',
        'corporation_id',
        'role_id',
        'group_id',
        'owner_corporation_name',
        'attacker_corporation_name',
        'eve_time',
        'notes',
        'dismissed_at',
        'created_by_user_id',
        'source_reference',
        // Family B (timer.* event) emission latches — see migration 000028 / 000031
        'emitted_upcoming_24h_at',
        'emitted_upcoming_6h_at',
        'emitted_upcoming_1h_at',
        'emitted_elapsed_at',
    ];

    protected $casts = [
        'eve_time'                 => 'datetime',
        'dismissed_at'             => 'datetime',
        'system_security'          => 'decimal:4',
        'emitted_upcoming_24h_at'  => 'datetime',
        'emitted_upcoming_6h_at'   => 'datetime',
        'emitted_upcoming_1h_at'   => 'datetime',
        'emitted_elapsed_at'       => 'datetime',
    ];

    /**
     * Event type → category group mapping. Used for the master filter chips
     * and for any grouped-rendering logic.
     */
    public const EVENT_GROUPS = [
        // fuel
        'fuel_warning'         => 'fuel',
        'fuel_critical'        => 'fuel',
        'fuel_final'           => 'fuel',
        'reagents_low'         => 'fuel',
        // tactical (attacks + manual ops)
        'under_attack'         => 'tactical',
        'reinforce_shield'     => 'tactical',
        'reinforce_armor'      => 'tactical',
        'reinforce_hull'       => 'tactical',
        'destroyed'            => 'tactical',
        'hostile_op'           => 'tactical',
        'defense_op'           => 'tactical',
        // lifecycle (anchoring / ownership changes)
        'anchor_start'         => 'lifecycle',
        'anchoring'            => 'lifecycle',
        'core_awaiting'        => 'lifecycle',
        'onlining'             => 'lifecycle',
        'anchor_complete'      => 'lifecycle',
        'unanchor_start'       => 'lifecycle',
        'unanchor_complete'    => 'lifecycle',
        'ownership_transferred' => 'lifecycle',
        // sov (sovereignty / capture / command-node activity)
        'sov_reinforced'       => 'sov',
        'command_node_spawned' => 'sov',
        'entosis_in_progress'  => 'sov',
    ];

    public const ALL_GROUPS = ['fuel', 'tactical', 'lifecycle', 'sov'];


    /**
     * Event types that describe a state the structure is sitting in rather
     * than a deadline. eve_time is when the state began and nothing in EVE
     * ends it on a clock, so these rows stay on the board until the state
     * resolves instead of ageing out like an elapsed timer.
     */
    public const OPEN_ENDED_TYPES = ['core_awaiting', 'reagents_low'];

    /** How the board words the time each open-ended state has lasted. */
    private const OPEN_ENDED_VERBS = [
        'core_awaiting' => 'waiting',
        'reagents_low'  => 'low for',
    ];

    /**
     * Human-readable badge labels per event_type. The board blade reads this
     * via the event_label accessor instead of str_replace('_', ' ', ...)
     * which produced confusing "REINFORCE HULL" for destruction events and
     * "ANCHOR START" instead of the more EVE-native "Anchoring Started".
     *
     * Fallback for any event_type not in this map: title-cased str_replace
     * of underscores, so an operator who adds a new event_type via a manual
     * op still gets a reasonable display label without a code change.
     */
    public const EVENT_LABELS = [
        // fuel
        'fuel_warning'          => 'Fuel Warning',
        'fuel_critical'         => 'Fuel Critical',
        'fuel_final'            => 'Fuel Final',
        'reagents_low'          => 'Cyno Reagents Low',
        // tactical (attack progression + destruction + manual ops)
        //
        // under_attack: CCP's StructureUnderAttack notification — a structure
        // is currently being shot but shields haven't dropped to 0 yet, so no
        // reinforce timer has started. Auto-dismissed after the ~15-min
        // auto-repair window passes (handled by PruneStructureBoardTimers).
        // Distinct from reinforce_shield which is the historical-but-unused
        // label for shield-down-state (CCP doesn't emit a notification for
        // that transition independent of LostShields → entered armor cycle).
        'under_attack'          => 'Under Attack',
        'reinforce_shield'      => 'Shield Reinforced',
        'reinforce_armor'       => 'Armor Reinforced',
        'reinforce_hull'        => 'Hull Reinforced',
        'destroyed'             => 'Destroyed',
        'hostile_op'            => 'Hostile Op',
        'defense_op'            => 'Defense Op',
        // lifecycle (anchoring + ownership changes)
        'anchor_start'          => 'Anchoring Started',
        'anchoring'             => 'Anchoring',
        'core_awaiting'         => 'Awaiting Quantum Core',
        'onlining'              => 'Onlining',
        'anchor_complete'       => 'Anchoring Complete',
        'unanchor_start'        => 'Unanchoring Started',
        'unanchor_complete'     => 'Unanchoring Complete',
        'ownership_transferred' => 'Ownership Transferred',
        // sov (sovereignty / capture / command-node activity)
        'sov_reinforced'        => 'Sov Reinforced',
        'command_node_spawned'  => 'Command Nodes Spawned',
        'entosis_in_progress'   => 'Entosis Active',
    ];

    // ============================================================
    // Relationships
    // ============================================================

    /**
     * The SeAT role gating this timer (if any). Nullable.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(\Seat\Web\Models\Acl\Role::class, 'role_id');
    }

    /**
     * The user who created this timer (null for auto-generated).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\Seat\Web\Models\User::class, 'created_by_user_id');
    }

    /**
     * Corporation (if set). Optional — the row might be global (null).
     */
    public function corporation(): BelongsTo
    {
        return $this->belongsTo(\Seat\Eveapi\Models\Corporation\CorporationInfo::class, 'corporation_id', 'corporation_id');
    }

    /**
     * Free-form tag rows attached to this timer. See TimerTag + the
     * `tags_list` accessor for a flat string array.
     */
    public function tags(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TimerTag::class, 'timer_id');
    }

    /**
     * Convenience accessor — returns this timer's tags as a sorted unique
     * array of strings. Falls back to empty array when no tags loaded.
     * Subscribers reading the cross-plugin event payload see the same shape.
     *
     * @return array<int, string>
     */
    public function getTagsListAttribute(): array
    {
        return $this->tags
            ->pluck('tag')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Replace this timer's tags with a fresh list. Normalizes (lowercase,
     * trimmed, deduped, capped at 16 tags), removes existing rows, inserts
     * the new set. Pass [] to clear all tags.
     */
    public function syncTags(array $tags): void
    {
        $normalized = collect($tags)
            ->map(fn ($t) => mb_strtolower(trim((string) $t)))
            ->filter(fn ($t) => $t !== '' && mb_strlen($t) <= 64)
            ->unique()
            ->take(16)
            ->values()
            ->all();

        // Two-step: delete + insert. Tiny table, no real cost.
        $this->tags()->delete();
        if (empty($normalized)) {
            return;
        }
        $now = Carbon::now();
        $rows = array_map(
            fn ($tag) => ['timer_id' => $this->id, 'tag' => $tag, 'created_at' => $now],
            $normalized
        );
        TimerTag::insert($rows);
    }

    // ============================================================
    // Scopes
    // ============================================================

    /**
     * Filter timers visible to a given user. Applies:
     *   - corporation scope (null OR matches user's corp IDs)
     *   - role gate (null OR matches user's role IDs)
     *
     * Admins with structure-manager.admin (or superuser) bypass both filters.
     */
    public function scopeVisibleTo($query, $user)
    {
        if (!$user) {
            // Anonymous — shouldn't reach here given 'auth' middleware, but defensive
            return $query->whereRaw('1=0');
        }

        // Admin bypass: see everything
        if ($user->isAdmin() || $user->can('structure-manager.admin')) {
            return $query;
        }

        $corpIds  = $this->resolveUserCorpIds($user);
        $roleIds  = $user->roles->pluck('id')->all();

        $query->where(function ($q) use ($corpIds) {
                $q->whereNull('corporation_id');
                if (!empty($corpIds)) {
                    $q->orWhereIn('corporation_id', $corpIds);
                }
            })
            ->where(function ($q) use ($roleIds) {
                $q->whereNull('role_id');
                if (!empty($roleIds)) {
                    $q->orWhereIn('role_id', $roleIds);
                }
            });

        // Opsec-sensitive events, which this corporation chooses for itself.
        // Hidden unless the viewer holds 'command-board.view-sensitive', or
        // the row carries a role gate, in which case the role filter above
        // has already held them to that role. While nobody has chosen, the
        // list is empty and nothing is hidden, which is how an install
        // upgrading from an earlier release keeps behaving as it did.
        $sensitive = app(SensitiveTimerPolicy::class)->types();

        if ($sensitive !== []
            && !$user->can('structure-manager.command-board.view-sensitive')
            && !$user->can('structure-manager.command-board.admin')) {
            $query->where(function ($q) use ($sensitive) {
                $q->whereNotIn('event_type', $sensitive)
                  ->orWhereNotNull('role_id');
            });
        }

        return $query;
    }

    /**
     * Active (not dismissed) timers.
     */
    public function scopeActive($query)
    {
        return $query->whereNull('dismissed_at');
    }

    /**
     * Timers within a given look-ahead window. Also includes recently-elapsed
     * timers (within 2 hours of now) so they remain on the board briefly for
     * post-event reference (matches raikia's "Current" cutoff).
     *
     * Open-ended rows are kept regardless of eve_time: a structure that has
     * been waiting for its core for three hours still needs someone to act.
     */
    public function scopeWithinWindow($query, int $daysAhead = 7)
    {
        $start = Carbon::now()->subHours(2);
        $end   = Carbon::now()->addDays($daysAhead);
        return $query->where(function ($q) use ($start, $end) {
            $q->whereBetween('eve_time', [$start, $end])
              ->orWhereIn('event_type', self::OPEN_ENDED_TYPES);
        });
    }

    /**
     * Filter by category group(s).
     */
    public function scopeInGroups($query, array $groups)
    {
        $types = array_keys(array_filter(
            self::EVENT_GROUPS,
            fn($group) => in_array($group, $groups, true)
        ));
        return $query->whereIn('event_type', $types);
    }

    // ============================================================
    // Accessors
    // ============================================================

    /**
     * Which category group this timer belongs to (fuel / tactical / lifecycle).
     */
    public function getCategoryGroupAttribute(): ?string
    {
        return self::EVENT_GROUPS[$this->event_type] ?? null;
    }

    /**
     * Human-readable badge label for the event_type. Reads from EVENT_LABELS
     * first, with a sensible fallback (title-case + underscore-to-space) so
     * an unknown event_type still renders without throwing.
     */
    public function getEventLabelAttribute(): string
    {
        if (isset(self::EVENT_LABELS[$this->event_type])) {
            return self::EVENT_LABELS[$this->event_type];
        }
        // Fallback: 'manual_op' -> 'Manual Op'
        return ucwords(str_replace('_', ' ', (string) $this->event_type));
    }

    /**
     * Pretty label for the secondary party (attacker / new owner / etc.)
     * depending on event_type. Returns null when the row carries no secondary
     * party for the current event_type, so the blade can skip the line.
     *
     * Examples:
     *   reinforce_*, destroyed, sov_*, entosis_*, command_node_spawned -> "Attacker"
     *   ownership_transferred                                           -> "Transferred to"
     *   anchor_*, unanchor_*, fuel_*                                    -> null (no party)
     */
    public function getSecondaryPartyLabelAttribute(): ?string
    {
        if (empty($this->attacker_corporation_name)) {
            return null;
        }
        return match (true) {
            $this->event_type === 'ownership_transferred' => 'Transferred to',
            $this->event_type === 'anchor_start' || $this->event_type === 'unanchor_start' => null,
            str_starts_with((string) $this->event_type, 'reinforce_') => 'Attacker',
            $this->event_type === 'destroyed' => 'Attacker',
            in_array($this->event_type, ['sov_reinforced', 'entosis_in_progress', 'command_node_spawned'], true) => 'Attacker',
            default => 'Attacker',
        };
    }

    /**
     * Is this timer elapsed (eve_time already passed)?
     */
    public function getIsElapsedAttribute(): bool
    {
        return $this->eve_time !== null && $this->eve_time->isPast();
    }

    /**
     * Does this row describe an ongoing state rather than a deadline?
     */
    public function getIsOpenEndedAttribute(): bool
    {
        return in_array($this->event_type, self::OPEN_ENDED_TYPES, true);
    }

    /**
     * How the board words the time an open-ended row has lasted, or null for
     * a row with a deadline.
     */
    public function getOpenEndedVerbAttribute(): ?string
    {
        return self::OPEN_ENDED_VERBS[$this->event_type] ?? null;
    }

    /**
     * Structure image URL for thumbnails. Uses type_id if available,
     * otherwise falls back to a generic Astrahus render.
     */
    public function getStructureImageAttribute(): string
    {
        $typeId = $this->structure_type_id ?? 35832; // Astrahus fallback
        return "https://images.evetech.net/types/{$typeId}/render?size=64";
    }

    /**
     * Is this timer event the FINAL defense window for its structure?
     *
     * True for reinforce_armor / reinforce_hull on medium Upwell structures
     * (Astrahus/Raitaru/Athanor), FLEX navigation (Ansiblex/Pharolux/Tenebrex),
     * and Equinox single-cycle structures (Metenox/Skyhook) — none of these
     * have a separate hull reinforce timer giving defenders a second
     * fleet-up opportunity. After this timer elapses, structure dies if
     * undefended.
     *
     * Delegates to StructureTimerMechanics so the source of truth lives in
     * one classification table (see that helper for the full reasoning).
     *
     * @see \StructureManager\Helpers\StructureTimerMechanics
     */
    public function getIsFinalTimerAttribute(): bool
    {
        return \StructureManager\Helpers\StructureTimerMechanics::isFinalTimer(
            (string) $this->event_type,
            $this->structure_type_id !== null ? (int) $this->structure_type_id : null
        );
    }

    /**
     * Is this timer visible only to a specific role?
     */
    public function getIsRoleGatedAttribute(): bool
    {
        return $this->role_id !== null;
    }

    /**
     * Is this a global (all-corps) timer?
     */
    public function getIsGlobalAttribute(): bool
    {
        return $this->corporation_id === null;
    }

    // ============================================================
    // Helpers
    // ============================================================

    /**
     * Derive the list of corporation IDs the given user has a character in.
     *
     * Uses character_affiliations joined via the user's linked characters.
     * Works whether the user's characters come from user_characters or the
     * newer SeAT v5 main/linked-character model by pulling all user-owned
     * refresh_tokens → characters → corporations.
     *
     * Cached per-request via a static lookup to avoid repeated queries.
     */
    protected function resolveUserCorpIds($user): array
    {
        static $cache = [];
        $userId = $user->id;

        if (isset($cache[$userId])) {
            return $cache[$userId];
        }

        // Pull all characters the user has associated + their current corp.
        // SeAT v5 pattern: user has many character_infos via refresh_tokens.
        $characterIds = \DB::table('refresh_tokens')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->pluck('character_id')
            ->all();

        if (empty($characterIds)) {
            return $cache[$userId] = [];
        }

        $corpIds = \DB::table('character_affiliations')
            ->whereIn('character_id', $characterIds)
            ->pluck('corporation_id')
            ->unique()
            ->filter()
            ->values()
            ->all();

        return $cache[$userId] = $corpIds;
    }

    /**
     * Public wrapper so controllers can reuse the same derivation
     * (e.g. to populate the filter dropdown with the user's corps).
     */
    public static function getUserCorpIds($user): array
    {
        return (new self())->resolveUserCorpIds($user);
    }

    // ============================================================
    // Factory helpers for auto-generation (used by dispatcher jobs in Phase 1b)
    // ============================================================

    /**
     * Upsert an auto-generated timer. Prefers matching on source_reference
     * (stable across status transitions — the same row evolves as a fuel
     * warning escalates to critical to final). Falls back to the unique
     * index key (source, event_type, structure_id, eve_time) for callers
     * that don't supply source_reference.
     *
     * Example source_reference conventions:
     *   "fuel:{structure_id}"                 — single row per structure;
     *                                           event_type evolves warning →
     *                                           critical → final in place
     *   "reinforce-armor:{notification_id}"   — one row per ESI notification
     *   "anchor-start:{structure_id}"         — one row per anchor cycle
     *
     * @param array $attrs fillable fields; MUST include source, event_type,
     *                     eve_time at minimum
     * @return self
     */
    public static function upsertAuto(array $attrs): self
    {
        // Several jobs write the board in the same minute. When two of them
        // deadlock, MariaDB rolls one back and asks for a retry; this retries
        // instead of failing whichever job happened to lose.
        return DB::transaction(fn () => self::upsertAutoOnce($attrs), 3);
    }

    /**
     * Dismiss whatever active rows carry this source_reference.
     *
     * Reads first and saves each row rather than issuing a bulk UPDATE.
     * source_reference is not indexed, so a bulk UPDATE has to lock every
     * active row it scans, and the fuel jobs ran one for each healthy
     * structure on every poll, which deadlocked against other jobs writing
     * the board. Saving each model also lets TimerObserver tell subscribers
     * the timer has gone, which a bulk UPDATE skips.
     *
     * @return int Rows dismissed
     */
    public static function dismissActive(string $sourceReference): int
    {
        $rows = self::where('source_reference', $sourceReference)
            ->whereNull('dismissed_at')
            ->get();

        foreach ($rows as $row) {
            $row->dismissed_at = Carbon::now();
            $row->save();
        }

        return $rows->count();
    }

    private static function upsertAutoOnce(array $attrs): self
    {
        // 1. Try to match an existing row by source_reference (preferred path)
        if (!empty($attrs['source_reference'])) {
            $existing = self::where('source_reference', $attrs['source_reference'])->first();
            if ($existing) {
                $existing->fill($attrs);
                $existing->save();
                return $existing;
            }
        }

        // 2. Fall back to unique-index dedup
        $dedupKey = [
            'source'       => $attrs['source'],
            'event_type'   => $attrs['event_type'],
            'structure_id' => $attrs['structure_id'] ?? null,
            'eve_time'     => $attrs['eve_time'],
        ];

        try {
            return self::updateOrCreate($dedupKey, $attrs);
        } catch (\Illuminate\Database\QueryException $e) {
            // Duplicate key race between two dispatchers — reload + update
            if (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), 'UNIQUE constraint')) {
                $row = self::where($dedupKey)->first();
                if ($row) {
                    $row->fill($attrs)->save();
                    return $row;
                }
            }
            throw $e;
        }
    }

    /**
     * Mark dismissed (soft — row stays for audit, just hidden by Active scope).
     */
    public function dismiss(?int $userId = null): void
    {
        $this->dismissed_at = Carbon::now();
        $this->save();
    }

    /**
     * Clear a dismissal (undismiss).
     */
    public function undismiss(): void
    {
        $this->dismissed_at = null;
        $this->save();
    }
}

<?php

namespace StructureManager\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use StructureManager\Helpers\FuelThresholds;
use StructureManager\Models\StarbaseFuelHistory;
use StructureManager\Models\StructureManagerSettings;
use StructureManager\Models\Timer;
use StructureManager\Models\WebhookConfiguration;
use StructureManager\Services\WebhookDispatcher;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Send Discord/Slack notifications for POSes with low fuel
 * 
 * UPDATED VERSION with:
 * - Multiple webhook support (up to 10 webhooks)
 * - Corporation filtering per webhook
 * - Per-webhook role mentions (different role pings per webhook)
 * - Improved strontium notification logic for 0 strontium cases
 * 
 * NOTIFICATION BEHAVIOR:
 * - Sends notifications ONLY on status changes (good → warning → critical)
 * - Optionally sends interval reminders during critical stage (configurable)
 * - Sends final alert 1 hour before POS goes offline
 * - For 0 strontium: only notifies once + on status changes (prevents spam)
 * - Properly handles Discord role mentions with allowed_mentions
 * - Each webhook can have its own role mention configuration
 * 
 * STATUS LEVELS:
 * - good: Above warning threshold (no alerts)
 * - warning: Between warning and critical thresholds
 * - critical: Below critical threshold
 * 
 * TRIGGERS:
 * 1. Status change (always)
 * 2. Final alert at 1 hour (always, once)
 * 3. Critical interval (optional, configurable, disabled for prolonged 0 strontium)
 */
class NotifyPosLowFuel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Max seconds the job is allowed to run before the worker kills it.
     * Webhook POSTs are bounded separately via Http::timeout below.
     *
     * MUST be less than queue.connections.redis.retry_after (960s default
     * in SeAT) — otherwise the queue worker reclaims the job and runs it
     * again in parallel, causing duplicate webhook dispatches. 600s gives
     * comfortable headroom for slow ESI + multi-corp SeAT installs.
     */
    public $timeout = 600;

    /**
     * How many times the job is retried if it throws.
     */
    public $tries = 3;

    /**
     * Delay (seconds) between retries, applied in sequence.
     */
    public $backoff = [60, 300, 900];

    /**
     * allow_overlap on the schedule only guards the console command, which
     * dispatches and returns. A retry backing off into the next tick would
     * otherwise run two passes over the same towers and the same board rows.
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('structure-manager:notify-pos-fuel'))
                ->dontRelease()
                ->expireAfter($this->timeout + 60),
        ];
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        \Log::channel('stack')->info('NotifyPosLowFuel: Job started');

        // Strontium no longer gets a board row. Close any that an older
        // version left open; once per run is plenty, and after the first
        // run there is normally nothing to find.
        Timer::where('source_reference', 'like', 'pos-strontium:%')
            ->whereNull('dismissed_at')
            ->get()
            ->each(function (Timer $timer) {
                $timer->dismissed_at = Carbon::now();
                $timer->save();
            });

        // State transitions run first and over EVERY tower, not just the
        // online ones the fuel pass looks at — a tower going offline is
        // precisely the case the fuel pass can no longer see.
        $stateNotifications = $this->notifyStateChanges();

        // Early bail if the remaining pos.* categories are disabled.
        if (!WebhookDispatcher::isCategoryEnabled('pos', 'fuel') && !WebhookDispatcher::isCategoryEnabled('pos', 'strontium')) {
            \Log::channel('stack')->debug('NotifyPosLowFuel: pos.fuel and pos.strontium are disabled; state changes still checked.');
            \Log::channel('stack')->info("NotifyPosLowFuel: Job completed, sent {$stateNotifications} notifications");
            return;
        }

        // POS thresholds — configurable per install via Settings UI. Wormhole
        // POS deployments need extended response times that fixed defaults
        // cannot accommodate, so these stay tunable (matches v1.0.11 behavior).
        // FuelThresholds::posXxx() reads from the settings table with the
        // class constants as fallback defaults.
        $fuelCriticalDays       = FuelThresholds::posFuelCritical();
        $fuelWarningDays        = FuelThresholds::posFuelWarning();
        $strontiumCriticalHours = FuelThresholds::posStrontiumCritical();
        $strontiumWarningHours  = FuelThresholds::posStrontiumWarning();
        $charterCriticalDays    = FuelThresholds::posCharterCritical();

        // Critical-stage alert intervals (cadence, operator-preference).
        $fuelCriticalInterval = StructureManagerSettings::get('pos_fuel_notification_interval', 0);
        $strontiumCriticalInterval = StructureManagerSettings::get('pos_strontium_notification_interval', 0);
        
        // Get strontium zero notification settings
        $strontiumZeroNotifyOnce = StructureManagerSettings::get('pos_strontium_zero_notify_once', true);
        $strontiumZeroGracePeriod = StructureManagerSettings::get('pos_strontium_zero_grace_period', 2);

        \Log::channel('stack')->info('NotifyPosLowFuel: Settings loaded', [
            'fuel_critical_days' => $fuelCriticalDays,
            'fuel_warning_days' => $fuelWarningDays,
            'fuel_interval' => $fuelCriticalInterval,
            'strontium_critical_hours' => $strontiumCriticalHours,
            'strontium_warning_hours' => $strontiumWarningHours,
            'strontium_interval' => $strontiumCriticalInterval,
            'strontium_zero_notify_once' => $strontiumZeroNotifyOnce,
            'strontium_zero_grace_period' => $strontiumZeroGracePeriod,
        ]);

        // Get latest history for all ONLINE (state = 4) and REINFORCED (state = 3) POSes
        // CRITICAL FIX: Only include POSes that STILL EXIST in corporation_starbases
        // This prevents notifications for unanchored/removed POSes that have stale history records
        $allPoses = StarbaseFuelHistory::select('starbase_fuel_history.starbase_id', 'starbase_fuel_history.corporation_id')
            ->whereIn('id', function($query) {
                $query->select(DB::raw('MAX(id)'))
                    ->from('starbase_fuel_history')
                    ->groupBy('starbase_id');
            })
            ->whereIn('starbase_fuel_history.state', [3, 4]) // Only ONLINE and REINFORCED POSes
            // CRITICAL: Verify POS still exists in current corporation holdings (ESI data)
            ->whereExists(function($query) {
                $query->select(DB::raw(1))
                    ->from('corporation_starbases')
                    ->whereColumn('corporation_starbases.starbase_id', 'starbase_fuel_history.starbase_id');
            })
            ->distinct()
            ->get();

        \Log::channel('stack')->info('NotifyPosLowFuel: Found ' . $allPoses->count() . ' ONLINE/REINFORCED POSes to check (verified in corporation_starbases)');

        $notificationsSent = 0;

        // Group POSes by corporation for efficient webhook filtering
        $posesByCorp = $allPoses->groupBy('corporation_id');

        foreach ($posesByCorp as $corpId => $corpPoses) {
            // Resolve category-specific bindings (fuel and strontium fire independently).
            $fuelBindings      = WebhookDispatcher::resolveBindings('pos', 'fuel', (int) $corpId);
            $strontiumBindings = WebhookDispatcher::resolveBindings('pos', 'strontium', (int) $corpId);

            if (empty($fuelBindings) && empty($strontiumBindings)) {
                \Log::channel('stack')->debug("NotifyPosLowFuel: No pos.* bindings for corporation {$corpId}");
                continue;
            }

            foreach ($corpPoses as $pos) {
                // Get the latest history record for this POS
                $latest = StarbaseFuelHistory::where('starbase_id', $pos->starbase_id)
                    ->orderBy('created_at', 'desc')
                    ->first();

                if (!$latest) {
                    continue;
                }
                
                // Double-check POS is still online or reinforced
                if (!in_array($latest->state, [3, 4])) {
                    \Log::channel('stack')->debug("NotifyPosLowFuel: Skipping POS {$latest->starbase_id} - not online/reinforced (state: {$latest->state})");
                    continue;
                }

                // CRITICAL FIX: Secondary check - verify POS still exists in corporation_starbases
                // This catches race conditions or POSes removed after initial query
                $posStillExists = DB::table('corporation_starbases')
                    ->where('starbase_id', $latest->starbase_id)
                    ->exists();

                if (!$posStillExists) {
                    \Log::channel('stack')->warning("NotifyPosLowFuel: Skipping POS {$latest->starbase_id} - no longer exists in corporation_starbases (unanchored/removed)");
                    continue;
                }

                \Log::channel('stack')->debug('NotifyPosLowFuel: Checking POS ' . $latest->starbase_id, [
                    'state' => $latest->state,
                    'corporation_id' => $latest->corporation_id,
                    'fuel_days_remaining' => $latest->fuel_days_remaining,
                    'strontium_hours_available' => $latest->strontium_hours_available,
                    'charter_days_remaining' => $latest->charter_days_remaining,
                    'last_fuel_status' => $latest->last_fuel_notification_status,
                    'last_fuel_at' => $latest->last_fuel_notification_at,
                ]);

                // On recovery to good status, clear the final-alert latches so a
                // future drop back into critical can fire a final alert again.
                $this->resetLatchesOnRecovery($latest, $fuelCriticalDays, $fuelWarningDays, $charterCriticalDays, $strontiumCriticalHours, $strontiumWarningHours);

                // Always upsert POS Structure Board timers regardless of
                // webhook binding state — the board shows pending events
                // even if no webhook is configured to ping them. The board
                // is a view of the alerts, so failing to write it must not
                // stop the alerts for this tower or the ones after it.
                try {
                    $this->upsertPosBoardTimers($latest, $fuelCriticalDays, $fuelWarningDays, $strontiumCriticalHours, $strontiumWarningHours, $charterCriticalDays);
                } catch (\Throwable $e) {
                    \Log::channel('stack')->warning("NotifyPosLowFuel: board timer for POS {$latest->starbase_id} not updated: " . $e->getMessage());
                }

                // Process fuel/charter notifications (pos.fuel category)
                if (!empty($fuelBindings) && $this->shouldSendFuelNotification($latest, $fuelCriticalDays, $fuelWarningDays, $fuelCriticalInterval, $charterCriticalDays)) {
                    \Log::channel('stack')->info('NotifyPosLowFuel: SENDING pos.fuel notification for POS ' . $latest->starbase_id . ' to ' . count($fuelBindings) . ' webhook(s)');
                    foreach ($fuelBindings as $binding) {
                        $this->sendFuelNotification($latest, $binding['webhook_url'], $fuelCriticalDays, $fuelWarningDays, $charterCriticalDays, $binding['role_mention'] ?? '');
                        $notificationsSent++;
                    }
                }

                // Process strontium notifications (pos.strontium category)
                if (!empty($strontiumBindings) && $this->shouldSendStrontiumNotification($latest, $strontiumCriticalHours, $strontiumWarningHours, $strontiumCriticalInterval, $strontiumZeroNotifyOnce, $strontiumZeroGracePeriod)) {
                    \Log::channel('stack')->info('NotifyPosLowFuel: SENDING pos.strontium notification for POS ' . $latest->starbase_id . ' to ' . count($strontiumBindings) . ' webhook(s)');
                    foreach ($strontiumBindings as $binding) {
                        $this->sendStrontiumNotification($latest, $binding['webhook_url'], $strontiumCriticalHours, $strontiumWarningHours, $binding['role_mention'] ?? '');
                        $notificationsSent++;
                    }
                }
            }
        }

        \Log::channel('stack')->info('NotifyPosLowFuel: Job completed, sent '
            . ($notificationsSent + $stateNotifications) . ' notifications'
            . ($stateNotifications > 0 ? " ({$stateNotifications} state change)" : ''));
    }

    /**
     * Upsert Structure Board timer rows for this POS's fuel + strontium state.
     *
     * One row per sub-event per POS (dedup via source_reference):
     *   - "pos-fuel:{starbase_id}"      for fuel/charter timing
     *   - "pos-strontium:{starbase_id}" for strontium timing
     *
     * Rows evolve in place across status transitions; soft-dismissed on
     * recovery to 'good'.
     */
    private function upsertPosBoardTimers($history, $fuelCriticalDays, $fuelWarningDays, $strontiumCriticalHours, $strontiumWarningHours, $charterCriticalDays): void
    {
        $fuelStatus = $this->determineFuelStatus($history, $fuelCriticalDays, $fuelWarningDays, $charterCriticalDays);
        $strStatus  = $this->determineStrontiumStatus($history, $strontiumCriticalHours, $strontiumWarningHours);

        $ownerName = DB::table('corporation_infos')
            ->where('corporation_id', $history->corporation_id)
            ->value('name');

        $systemName = $history->metadata['system_name'] ?? null;

        // --- Fuel/charter row ---
        // POS fuel + charters are LEGIT board events: when they run out, the
        // POS goes offline. Same semantic as Upwell fuel.
        $fuelEventType = $fuelStatus === 'critical' ? 'fuel_critical'
            : ($fuelStatus === 'warning' ? 'fuel_warning' : null);

        // When does the POS actually go offline? Need to consider BOTH fuel
        // and charters as limiting factors. determineFuelStatus already does
        // this for status classification; mirror the same min() here so
        // eve_time on the board reflects the actual depletion (a high-sec POS
        // with 30d fuel but 5d charters goes offline in 5 days, not 30).
        $actualDays = $history->actual_days_remaining ?? $history->fuel_days_remaining ?? 0;
        if ($history->requires_charters && $history->charter_days_remaining !== null) {
            $actualDays = min($actualDays, $history->charter_days_remaining);
        }

        // Count from when the reading was taken, not from now. The reading
        // only changes when fuel does, so anchoring on it gives the same
        // expiry on every poll: the row stops creeping later by one poll
        // interval each run, and an unchanged tower causes no write at all.
        $readAt = $history->created_at ? Carbon::parse($history->created_at) : Carbon::now();
        $fuelExpires = $readAt->copy()->addHours(max(0, $actualDays * 24));

        if ($fuelEventType === null) {
            Timer::dismissActive("pos-fuel:{$history->starbase_id}");
        } else {
            Timer::upsertAuto([
                'source'                 => 'auto_fuel',
                'event_type'             => $actualDays * 24 <= 1 ? 'fuel_final' : $fuelEventType,
                'severity'               => $fuelStatus === 'critical' ? 'critical' : 'warning',
                'structure_id'           => $history->starbase_id,
                'structure_name'         => $history->starbase_name ?? 'Unnamed POS',
                'structure_type'         => $history->metadata['tower_type'] ?? 'Control Tower',
                // structure_type_id is critical for icon rendering — Timer
                // model's getStructureImageAttribute falls back to Astrahus
                // (35832) when null, which made every POS render with an
                // Upwell-default icon.
                'structure_type_id'      => $history->tower_type_id ?? null,
                'system_name'            => $systemName,
                'corporation_id'         => $history->corporation_id,
                'owner_corporation_name' => $ownerName,
                'eve_time'               => $fuelExpires,
                'source_reference'       => "pos-fuel:{$history->starbase_id}",
                'dismissed_at'           => null,
            ]);
        }

        // --- Strontium row: REMOVED (was a semantic mismatch) ---
        // POS strontium is a defensive reagent that consumes only when the
        // POS is in REINFORCED state to extend the reinforcement timer. It
        // is NOT fuel and a low-strontium POS does NOT go offline during
        // normal operation — operators just have less defense if attacked.
        //
        // Per the Structure Board's EVENT_GROUPS contract (Timer.php), the
        // 'fuel' group is for resources that, when depleted, take the
        // structure offline (Upwell fuel, POS fuel + charters). Strontium
        // doesn't fit that and shouldn't pollute the board with rows that
        // aren't actionable timers.
        //
        // The webhook notification path for low strontium continues to fire
        // independently from this method (see processStarbase upstream),
        // so operators still get the alert via Discord/Slack — just no
        // misleading "fuel warning" entries on the board.
        //
        // Existing pos-strontium:* board rows from previous SM versions are
        // cleaned up by the migration shipped alongside this change, and
        // handle() closes any stragglers once per run.
    }

    /**
     * Clear final-alert flags once fuel/strontium have recovered out of critical.
     *
     * Previously the `*_final_alert_sent` flags were set true when a final alert
     * fired and were only ever cleared by the orphan-cleanup path. That meant a
     * POS could receive a final alert once, be refuelled, and then never again
     * fire a final alert even when legitimately dropping to 1 hour remaining.
     *
     * We reset as soon as status leaves 'critical' (i.e. becomes 'warning' or
     * 'good'). This covers partial refuels that don't fully restore the bay, at
     * the cost of re-arming on every recovery above the critical threshold.
     */
    private function resetLatchesOnRecovery($history, $fuelCriticalDays, $fuelWarningDays, $charterCriticalDays, $strontiumCriticalHours, $strontiumWarningHours)
    {
        $fuelStatus = $this->determineFuelStatus($history, $fuelCriticalDays, $fuelWarningDays, $charterCriticalDays);
        $strontiumStatus = $this->determineStrontiumStatus($history, $strontiumCriticalHours, $strontiumWarningHours);
        $dirty = false;

        if ($fuelStatus !== 'critical' && ($history->fuel_final_alert_sent ?? false)) {
            $history->fuel_final_alert_sent = false;
            $dirty = true;
            \Log::channel('stack')->debug("NotifyPosLowFuel: Reset fuel_final_alert_sent for POS {$history->starbase_id} (recovered to {$fuelStatus})");
        }

        if ($strontiumStatus !== 'critical' && ($history->strontium_final_alert_sent ?? false)) {
            $history->strontium_final_alert_sent = false;
            $dirty = true;
            \Log::channel('stack')->debug("NotifyPosLowFuel: Reset strontium_final_alert_sent for POS {$history->starbase_id} (recovered to {$strontiumStatus})");
        }

        if ($dirty) {
            $history->save();
        }
    }

    /**
     * Determine if fuel/charter notification should be sent
     * (No changes from original - keeping same logic)
     */
    private function shouldSendFuelNotification($history, $criticalDays, $warningDays, $criticalInterval, $charterCriticalDays)
    {
        // Calculate current status based on remaining fuel/charters
        $currentStatus = $this->determineFuelStatus($history, $criticalDays, $warningDays, $charterCriticalDays);
        
        \Log::channel('stack')->debug("NotifyPosLowFuel: shouldSendFuelNotification for POS {$history->starbase_id}", [
            'current_status' => $currentStatus,
            'last_status' => $history->last_fuel_notification_status,
            'fuel_days' => $history->fuel_days_remaining,
            'charter_days' => $history->charter_days_remaining,
            'critical_threshold' => $criticalDays,
            'warning_threshold' => $warningDays,
        ]);
        
        // No alerts for good status
        if ($currentStatus === 'good') {
            return false;
        }
        
        $lastStatus = $history->last_fuel_notification_status;
        $lastNotificationAt = $history->last_fuel_notification_at;
        $finalAlertSent = $history->fuel_final_alert_sent ?? false;
        
        // Check for final alert (1 hour remaining).
        // Guard: require hoursRemaining > 0 to avoid spurious alerts when the tracker
        // hasn't populated fuel data yet (ESI lag on newly-anchored POSes or right
        // after orphan-cleanup creates a zeroed record).
        $actualDays = $history->actual_days_remaining ?? $history->fuel_days_remaining;
        $hoursRemaining = $actualDays * 24;

        if ($hoursRemaining > 0 && $hoursRemaining <= 1 && !$finalAlertSent) {
            \Log::channel('stack')->info("NotifyPosLowFuel: FINAL ALERT triggered for POS {$history->starbase_id} (< 1 hour remaining)");
            return true;
        }
        
        // Trigger #1: Status change (good → warning, warning → critical, or good → critical)
        if ($lastStatus !== $currentStatus) {
            \Log::channel('stack')->info("NotifyPosLowFuel: Status change detected for POS {$history->starbase_id}: {$lastStatus} → {$currentStatus}");
            return true;
        }
        
        // Trigger #2: Critical interval reminders (only in critical stage)
        if ($currentStatus === 'critical' && $criticalInterval > 0 && $lastNotificationAt) {
            $hoursSinceLastNotification = Carbon::now()->diffInHours($lastNotificationAt, true);

            if ($hoursSinceLastNotification >= $criticalInterval) {
                \Log::channel('stack')->info("NotifyPosLowFuel: Critical interval reached for POS {$history->starbase_id} ({$hoursSinceLastNotification}h since last notification, interval: {$criticalInterval}h)");
                return true;
            }
        }

        return false;
    }

    /**
     * Determine fuel/charter status level
     * (No changes from original)
     */
    private function determineFuelStatus($history, $criticalDays, $warningDays, $charterCriticalDays)
    {
        // Use actual_days_remaining (considers limiting factor) or fall back to fuel_days_remaining
        $daysRemaining = $history->actual_days_remaining ?? $history->fuel_days_remaining;
        
        // Check if charters are the limiting factor (high-sec only)
        if ($history->requires_charters && $history->charter_days_remaining !== null) {
            $daysRemaining = min($daysRemaining, $history->charter_days_remaining);
        }
        
        if ($daysRemaining < $criticalDays) {
            return 'critical';
        } elseif ($daysRemaining < $warningDays) {
            return 'warning';
        }
        
        return 'good';
    }
    
    /**
     * Determine if strontium notification should be sent
     * 
     * UPDATED: Improved logic for 0 strontium to prevent spam
     * 
     * @param StarbaseFuelHistory $history Latest fuel history record
     * @param int $criticalHours Critical threshold in hours
     * @param int $warningHours Warning threshold in hours
     * @param int $criticalInterval Hours between reminders in critical stage (0 = disabled)
     * @param bool $zeroNotifyOnce Whether to only notify once for prolonged 0 strontium
     * @param int $zeroGracePeriod Hours to wait before considering 0 strontium as "accepted risk"
     * @return bool
     */
    private function shouldSendStrontiumNotification($history, $criticalHours, $warningHours, $criticalInterval, $zeroNotifyOnce = true, $zeroGracePeriod = 2)
    {
        // Calculate current status
        $currentStatus = $this->determineStrontiumStatus($history, $criticalHours, $warningHours);
        
        \Log::channel('stack')->debug("NotifyPosLowFuel: shouldSendStrontiumNotification for POS {$history->starbase_id}", [
            'current_status' => $currentStatus,
            'last_status' => $history->last_strontium_notification_status,
            'strontium_hours' => $history->strontium_hours_available,
            'state' => $history->state,
            'critical_threshold' => $criticalHours,
            'warning_threshold' => $warningHours,
        ]);
        
        // No alerts for good status
        if ($currentStatus === 'good') {
            return false;
        }
        
        $lastStatus = $history->last_strontium_notification_status;
        $lastNotificationAt = $history->last_strontium_notification_at;
        $finalAlertSent = $history->strontium_final_alert_sent ?? false;
        $hoursRemaining = $history->strontium_hours_available ?? 0;
        
        // SPECIAL CASE: Zero strontium handling for ONLINE POSes
        if ($hoursRemaining <= 0 && $history->state === 4 && $zeroNotifyOnce) {
            // If we've been at 0 strontium for more than grace period, treat it as "owner doesn't care"
            if ($lastNotificationAt) {
                $hoursSinceFirst = Carbon::now()->diffInHours($lastNotificationAt, true);
                
                if ($hoursSinceFirst >= $zeroGracePeriod) {
                    // After grace period, only notify on status changes
                    // This prevents spam for POSes that owner intentionally runs with 0 strontium
                    if ($lastStatus === $currentStatus) {
                        \Log::channel('stack')->debug("NotifyPosLowFuel: Skipping repeat notification for POS {$history->starbase_id} - 0 strontium past grace period ({$hoursSinceFirst}h)");
                        return false;
                    }
                }
            }
        }
        
        // Check for final alert (30 minutes remaining)
        if ($hoursRemaining <= 0.5 && !$finalAlertSent && $hoursRemaining > 0) {
            \Log::channel('stack')->info("NotifyPosLowFuel: FINAL STRONTIUM ALERT triggered for POS {$history->starbase_id} (< 30 min remaining)");
            return true;
        }
        
        // Trigger #1: Status change
        if ($lastStatus !== $currentStatus) {
            \Log::channel('stack')->info("NotifyPosLowFuel: Strontium status change detected for POS {$history->starbase_id}: {$lastStatus} → {$currentStatus}");
            return true;
        }
        
        // Trigger #2: Critical interval reminders (only in critical stage)
        // Skip interval notifications for 0 strontium if setting enabled
        if ($hoursRemaining <= 0 && $history->state === 4 && $zeroNotifyOnce) {
            return false; // Don't send interval reminders for 0 strontium on online POSes
        }
        
        if ($currentStatus === 'critical' && $criticalInterval > 0 && $lastNotificationAt) {
            $hoursSinceLastNotification = Carbon::now()->diffInHours($lastNotificationAt, true);

            if ($hoursSinceLastNotification >= $criticalInterval) {
                \Log::channel('stack')->info("NotifyPosLowFuel: Critical strontium interval reached for POS {$history->starbase_id} ({$hoursSinceLastNotification}h since last notification, interval: {$criticalInterval}h)");
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Determine strontium status level
     * (No changes from original)
     */
    private function determineStrontiumStatus($history, $criticalHours, $warningHours)
    {
        $hoursRemaining = $history->strontium_hours_available ?? 0;
        
        if ($hoursRemaining < $criticalHours) {
            return 'critical';
        } elseif ($hoursRemaining < $warningHours) {
            return 'warning';
        }
        
        return 'good';
    }

    /**
     * Send fuel notification
     * (Keeping original logic, just changed signature slightly)
     */
    private function sendFuelNotification($history, $webhookUrl, $criticalDays, $warningDays, $charterCriticalDays, $roleMention = '')
    {
        $status = $this->determineFuelStatus($history, $criticalDays, $warningDays, $charterCriticalDays);
        $actualDays = $history->actual_days_remaining ?? $history->fuel_days_remaining;
        $hoursRemaining = $actualDays * 24;
        $isFinalAlert = ($hoursRemaining <= 1);

        $alerts = [];

        // Fuel blocks alert
        if ($history->fuel_days_remaining < $warningDays) {
            $isLimitingFactor = ($history->limiting_factor === 'fuel');
            $alerts[] = [
                'resource' => 'Fuel Blocks',
                'current' => number_format($history->fuel_blocks_quantity) . ' blocks',
                'remaining' => $this->formatDaysHours($history->fuel_days_remaining),
                'threshold' => $status === 'critical' ? "{$criticalDays} days" : "{$warningDays} days",
                'type' => $status,
                'is_limiting' => $isLimitingFactor,
            ];
        }

        // Charter alert (high-sec only)
        if ($history->requires_charters && $history->charter_days_remaining < $charterCriticalDays) {
            $isLimitingFactor = ($history->limiting_factor === 'charter');
            $alerts[] = [
                'resource' => 'Sovereignty Charters',
                'current' => number_format($history->charter_quantity) . ' charters',
                'remaining' => $this->formatDaysHours($history->charter_days_remaining),
                'threshold' => "{$charterCriticalDays} days",
                'type' => 'critical',
                'is_limiting' => $isLimitingFactor,
            ];
        }

        $posData = [
            'starbase_id' => $history->starbase_id,
            'name' => $history->starbase_name ?? 'Unnamed POS',
            'system' => $history->metadata['system_name'] ?? 'Unknown System',
            'tower_type' => $history->metadata['tower_type'] ?? 'Unknown',
            'space_type' => $history->space_type,
            'alerts' => $alerts,
            'updated_at' => $history->created_at,
            'alert_category' => 'fuel',
        ];

        $title = $isFinalAlert ? 'FINAL ALERT: POS Going Offline!' : 
                ($status === 'critical' ? 'Critical: Fuel/Charter Low' : 'Warning: Fuel/Charter Low');

        $this->sendDiscordNotification($webhookUrl, [$posData], $status, $roleMention, 'Fuel/Charter', $isFinalAlert, $title);

        // Update tracking in database
        $history->last_fuel_notification_status = $status;
        $history->last_fuel_notification_at = Carbon::now();
        if ($isFinalAlert) {
            $history->fuel_final_alert_sent = true;
        }
        $history->save();
    }

    /**
     * Send strontium notification
     * 
     * UPDATED: Better messages for 0 strontium based on POS state
     */
    private function sendStrontiumNotification($history, $webhookUrl, $criticalHours, $warningHours, $roleMention = '')
    {
        $status = $this->determineStrontiumStatus($history, $criticalHours, $warningHours);
        $hoursRemaining = $history->strontium_hours_available ?? 0;
        $isFinalAlert = ($hoursRemaining <= 0.5 && $hoursRemaining > 0);

        $alerts = [];

        // Determine appropriate message based on strontium level and POS state
        $resourceMessage = 'Strontium Clathrates';
        $remainingMessage = $this->formatDaysHours($hoursRemaining / 24);
        
        // UPDATED: Better messaging for 0 strontium
        if ($hoursRemaining <= 0) {
            if ($history->state === 4) {
                // Online POS with 0 strontium
                $resourceMessage = 'Strontium Clathrates - Structure in Possible Danger';
                $remainingMessage = '0h (No reinforcement protection)';
            } elseif ($history->state === 3) {
                // Reinforced POS with 0 strontium
                $resourceMessage = 'Strontium Clathrates - Structure in Danger!';
                $remainingMessage = '0h (CRITICAL: No reinforcement timer!)';
                $status = 'critical'; // Force critical status
            }
        }

        $alerts[] = [
            'resource' => $resourceMessage,
            'current' => number_format($history->strontium_quantity) . ' units',
            'remaining' => $remainingMessage,
            'threshold' => $status === 'critical' ? "{$criticalHours} hours" : "{$warningHours} hours",
            'type' => $status,
            'is_limiting' => false,
        ];

        $posData = [
            'starbase_id' => $history->starbase_id,
            'name' => $history->starbase_name ?? 'Unnamed POS',
            'system' => $history->metadata['system_name'] ?? 'Unknown System',
            'tower_type' => $history->metadata['tower_type'] ?? 'Unknown',
            'space_type' => $history->space_type,
            'alerts' => $alerts,
            'updated_at' => $history->created_at,
            'alert_category' => 'strontium',
        ];

        // UPDATED: Better title for 0 strontium cases
        if ($hoursRemaining <= 0) {
            $title = $history->state === 4 ? 
                'Warning: Structure in Possible Danger (No Strontium)' : 
                'CRITICAL: Structure in Danger! (No Strontium)';
        } else {
            $title = $isFinalAlert ? 'FINAL ALERT: Strontium Depleted!' : 
                    ($status === 'critical' ? 'Critical: Strontium Low' : 'Warning: Strontium Low');
        }

        $this->sendDiscordNotification($webhookUrl, [$posData], $status, $roleMention, 'Strontium', $isFinalAlert, $title);

        // Update tracking in database
        $history->last_strontium_notification_status = $status;
        $history->last_strontium_notification_at = Carbon::now();
        if ($isFinalAlert) {
            $history->strontium_final_alert_sent = true;
        }
        $history->save();
    }

    /**
     * Send Discord webhook notification with proper mention handling
     * (No changes from original)
     */
    private function sendDiscordNotification($webhookUrl, $poses, $severity, $roleMention = '', $category = 'POS', $isFinalAlert = false, $titleOverride = null)
    {
        $color = ($severity == 'critical' || $isFinalAlert) ? 15158332 : 16776960; // Red or Yellow
        $icon = $isFinalAlert ? '🚨' : ($severity == 'critical' ? '🔴' : '⚠️');
        $title = $titleOverride ?? ($severity == 'critical' ? "CRITICAL $category Alert" : "Warning: $category Low");

        $embeds = [];

        foreach ($poses as $pos) {
            $fields = [];

            // POS Info
            $fields[] = [
                'name' => '📍 Location',
                'value' => "{$pos['system']} ({$pos['space_type']})",
                'inline' => true,
            ];

            $fields[] = [
                'name' => '🏗️ Tower Type',
                'value' => $pos['tower_type'],
                'inline' => true,
            ];

            $fields[] = [
                'name' => '⏰ Last Update',
                'value' => $pos['updated_at']->diffForHumans(),
                'inline' => true,
            ];

            // Resource alerts
            foreach ($pos['alerts'] as $alert) {
                $emoji = ($alert['type'] == 'critical' || $isFinalAlert) ? '🔴' : '🟡';
                
                // Add limiting factor badge or final alert badge
                $badge = '';
                if ($isFinalAlert) {
                    $badge = ' **[GOING OFFLINE]**';
                } elseif (isset($alert['is_limiting']) && $alert['is_limiting']) {
                    $badge = ' **[LIMITING FACTOR]**';
                }
                
                $fields[] = [
                    'name' => "{$emoji} {$alert['resource']}{$badge}",
                    'value' => "**Current:** {$alert['current']}\n**Remaining:** {$alert['remaining']}\n**Threshold:** {$alert['threshold']}",
                    'inline' => false,
                ];
            }

            $embeds[] = [
                'title' => "{$icon} {$pos['name']}",
                'color' => $color,
                'fields' => $fields,
                'footer' => [
                    'text' => 'SeAT Structure Manager | POS ID: ' . $pos['starbase_id'],
                ],
                'timestamp' => $pos['updated_at']->toIso8601String(),
            ];
        }

        // Shared with the state-change path so both parse mentions identically.
        [$content, $allowedMentions] = $this->buildMention(
            $roleMention,
            $severity === 'critical' || $isFinalAlert
        );

        $content .= "**{$title}**" . (count($poses) > 0 ? " - " . count($poses) . " POS(es) need attention" : "");

        $payload = [
            'content' => $content,
            'embeds' => $embeds,
            'username' => 'SeAT Structure Manager',
            'allowed_mentions' => $allowedMentions,
        ];

        // SECURITY: revalidate the stored URL every time it is about to be posted
        // to, because a DB-level tamper would otherwise reach any host. The settings
        // page also validates on save; this is a defense-in-depth check.
        if (!WebhookConfiguration::isValidWebhookUrl($webhookUrl)) {
            Log::error("NotifyPosLowFuel: Refusing to POST to an invalid webhook URL (not a Discord/Slack https URL). Edit the webhook in settings to re-save.");
            return;
        }

        // v2.0.0 — route through WebhookDeliveryService so the delivery
        // outcome (status code, latency, error) gets recorded to
        // structure_manager_webhook_deliveries for the diagnostic panel.
        $alertType = $isFinalAlert ? 'FINAL' : $severity;
        $summary = sprintf('%s %s alert — %d POS(es)', $alertType, $category, count($poses));
        // $category is the embed's display label ("Fuel/Charter", "Strontium"),
        // so map it to the notification category these alerts are bound under.
        $categoryKey = $category === 'Strontium' ? 'pos.strontium' : 'pos.fuel';
        \StructureManager\Services\WebhookDeliveryService::sendByUrl(
            $webhookUrl,
            $payload,
            $categoryKey,
            $summary
        );
    }

    /**
     * POS states worth telling the operator about when a tower moves into
     * them, and how loudly.
     *
     * SeAT stores state as a lowercase string on corporation_starbases, so
     * these keys are compared directly rather than going through the integer
     * mapping the history table uses.
     *
     * Reinforced is the one that matters most: a tower does not reinforce on
     * its own, so entering that state means it is being shot and a timer is
     * running. Only reinforced carries a role mention; the rest are
     * informational and would be noise as pings.
     */
    private const STATE_ALERTS = [
        'reinforced'  => ['severity' => 'critical', 'icon' => '🔴', 'label' => 'Reinforced',  'mention' => true,
                          'note' => 'The tower is under attack and its reinforcement timer is running. Strontium is being consumed.'],
        'offline'     => ['severity' => 'warning',  'icon' => '⚠️', 'label' => 'Offline',     'mention' => false,
                          'note' => 'The tower is down. It burns no fuel, runs no services, and cannot reinforce if attacked.'],
        'unanchored'  => ['severity' => 'warning',  'icon' => '⚠️', 'label' => 'Unanchored',  'mention' => false,
                          'note' => 'The tower is no longer anchored in space.'],
        'online'      => ['severity' => 'good',     'icon' => '🟢', 'label' => 'Online',      'mention' => false,
                          'note' => 'The tower is back online and consuming fuel again.'],
        'onlining'    => ['severity' => 'info',     'icon' => '🔵', 'label' => 'Onlining',    'mention' => false,
                          'note' => 'The tower is coming online.'],
        'unanchoring' => ['severity' => 'info',     'icon' => '🔵', 'label' => 'Unanchoring', 'mention' => false,
                          'note' => 'The tower is being unanchored.'],
    ];

    /**
     * How long a tower's last seen state is remembered. Any value longer than
     * the poll gap works; 30 days simply means a tower that vanishes and comes
     * back is still recognised rather than re-seeding silently.
     */
    private const STATE_CACHE_DAYS = 30;

    /**
     * Alert on POS state transitions (pos.lifecycle).
     *
     * Reads state straight from corporation_starbases for EVERY tower, not
     * just the online ones the fuel pass looks at, because a tower dropping
     * offline is exactly the transition the fuel pass can no longer observe.
     *
     * The previous state is held in cache rather than derived from history:
     * history is the tracker's record and is deliberately quiet while a tower
     * sits in a non-online state, so it cannot be relied on as the "what did
     * we last see" signal. A tower seen for the first time seeds the cache
     * silently, so upgrading does not alert on every tower at once.
     *
     * @return int notifications sent
     */
    private function notifyStateChanges(): int
    {
        if (! Schema::hasTable('corporation_starbases')) {
            return 0;
        }

        if (! WebhookDispatcher::isCategoryEnabled('pos', 'lifecycle')) {
            return 0;
        }

        $towers = DB::table('corporation_starbases as cs')
            ->join('invTypes as it', 'cs.type_id', '=', 'it.typeID')
            ->leftJoin('mapDenormalize as md', 'cs.system_id', '=', 'md.itemID')
            ->leftJoin('corporation_assets as ca', 'cs.starbase_id', '=', 'ca.item_id')
            ->where('it.groupID', 365) // Control Tower group
            ->select(
                'cs.starbase_id',
                'cs.corporation_id',
                'cs.state',
                'it.typeName as tower_type',
                'md.itemName as system_name',
                'md.security as system_security',
                'ca.name as starbase_name'
            )
            ->get();

        $sent = 0;

        foreach ($towers as $tower) {
            $current = strtolower(trim((string) $tower->state));

            if ($current === '') {
                continue;
            }

            $cacheKey = 'sm:pos_state:' . $tower->starbase_id;
            $previous = Cache::get($cacheKey);

            Cache::put($cacheKey, $current, Carbon::now()->addDays(self::STATE_CACHE_DAYS));

            // First sighting, or nothing moved.
            if ($previous === null || $previous === $current) {
                continue;
            }

            // Logged whether or not a webhook is bound, so the transition is
            // visible to an operator reading the log even with no routing set up.
            Log::channel('stack')->info(sprintf(
                'NotifyPosLowFuel: POS %d (%s) changed state %s -> %s',
                $tower->starbase_id,
                $tower->starbase_name ?? $tower->tower_type,
                $previous,
                $current
            ));

            $spec = self::STATE_ALERTS[$current] ?? null;

            if ($spec === null) {
                continue;
            }

            $bindings = WebhookDispatcher::resolveBindings('pos', 'lifecycle', (int) $tower->corporation_id);

            if (empty($bindings)) {
                continue;
            }

            foreach ($bindings as $binding) {
                $this->sendStateChangeNotification(
                    $tower,
                    $previous,
                    $spec,
                    $binding['webhook_url'],
                    $binding['role_mention'] ?? ''
                );
                $sent++;
            }
        }

        if ($sent > 0) {
            Log::channel('stack')->info("NotifyPosLowFuel: sent {$sent} pos.lifecycle notification(s)");
        }

        return $sent;
    }

    /**
     * Build and dispatch a single POS state-change embed.
     *
     * @param object $tower   Row from corporation_starbases joined to the SDE
     * @param string $previous Previous state string
     * @param array  $spec     Matching entry from STATE_ALERTS
     */
    private function sendStateChangeNotification($tower, string $previous, array $spec, string $webhookUrl, string $roleMention = '')
    {
        $colors = [
            'critical' => 15158332, // red
            'warning'  => 16776960, // yellow
            'good'     => 3066993,  // green
            'info'     => 3447003,  // blue
        ];

        $spaceType = 'Unknown';
        if ($tower->system_security !== null) {
            if ($tower->system_security >= \StructureManager\Helpers\PosFuelCalculator::HIGH_SEC_THRESHOLD) {
                $spaceType = 'High-Sec';
            } elseif ($tower->system_security > 0) {
                $spaceType = 'Low-Sec';
            } else {
                $spaceType = 'Null-Sec';
            }
        }

        $embed = [
            'title'  => $spec['icon'] . ' ' . ($tower->starbase_name ?? $tower->tower_type),
            'color'  => $colors[$spec['severity']] ?? $colors['info'],
            'fields' => [
                [
                    'name'   => '📍 Location',
                    'value'  => ($tower->system_name ?? 'Unknown') . " ({$spaceType})",
                    'inline' => true,
                ],
                [
                    'name'   => '🏗️ Tower Type',
                    'value'  => $tower->tower_type,
                    'inline' => true,
                ],
                [
                    'name'   => '🔄 State Change',
                    'value'  => ucfirst($previous) . ' → **' . $spec['label'] . '**',
                    'inline' => true,
                ],
                [
                    'name'   => $spec['icon'] . ' What this means',
                    'value'  => $spec['note'],
                    'inline' => false,
                ],
            ],
            'footer' => [
                'text' => 'SeAT Structure Manager | POS ID: ' . $tower->starbase_id,
            ],
            'timestamp' => Carbon::now()->toIso8601String(),
        ];

        [$content, $allowedMentions] = $this->buildMention($roleMention, (bool) $spec['mention']);

        $content .= sprintf('**POS %s: %s**', $spec['label'], $tower->starbase_name ?? $tower->tower_type);

        $payload = [
            'content'          => $content,
            'embeds'           => [$embed],
            'username'         => 'SeAT Structure Manager',
            'allowed_mentions' => $allowedMentions,
        ];

        // Same defense-in-depth revalidation the fuel path does: a DB-level
        // tamper must not be able to reach an arbitrary host.
        if (! WebhookConfiguration::isValidWebhookUrl($webhookUrl)) {
            Log::error('NotifyPosLowFuel: Refusing to POST to an invalid webhook URL (not a Discord/Slack https URL). Edit the webhook in settings to re-save.');

            return;
        }

        \StructureManager\Services\WebhookDeliveryService::sendByUrl(
            $webhookUrl,
            $payload,
            'pos.lifecycle',
            sprintf('%s state change — %s to %s', $spec['severity'], $previous, $spec['label'])
        );
    }

    /**
     * Build the Discord content prefix and allowed_mentions for a role ping.
     *
     * Extracted unchanged from the fuel path so both alert families parse
     * mentions identically, and so allowed_mentions stays restrictive: only
     * the specific role or user id being pinged is ever permitted.
     *
     * @return array{0: string, 1: array}
     */
    private function buildMention(string $roleMention, bool $shouldMention): array
    {
        $content = '';
        $allowedMentions = [
            'parse' => [],
            'users' => [],
            'roles' => [],
        ];

        if ($shouldMention && ! empty($roleMention)) {
            $mention = trim($roleMention);

            if (preg_match('/^<@&(\d+)>$/', $mention, $m)) {
                $content = "<@&{$m[1]}> ";
                $allowedMentions['roles'][] = $m[1];
            } elseif (preg_match('/^<@!?(\d+)>$/', $mention, $m)) {
                $content = "<@{$m[1]}> ";
                $allowedMentions['users'][] = $m[1];
            } elseif (preg_match('/^\d+$/', $mention)) {
                $content = "<@&{$mention}> ";
                $allowedMentions['roles'][] = $mention;
            }
        }

        return [$content, $allowedMentions];
    }

    /**
     * Format a whole-cycle day figure as "Nd Nh".
     *
     * Recover total hours with round() rather than flooring the fractional
     * day. Days are stored to 2 decimal places, so one hour round-trips as
     * 0.04 and flooring 0.04 * 24 = 0.96 yields 0. That is how an embed came
     * to read "Current: 24 blocks ... Remaining: 0h" for a tower holding a
     * full cycle. Every caller passes a whole-hour value (fuel and charter
     * days both count complete cycles), so the recovery is exact.
     *
     * The POS detail page does the same thing for the same reason.
     */
    private function formatDaysHours($days)
    {
        $totalHours = (int) round($days * 24);

        $wholeDays = intdiv($totalHours, 24);
        $hours     = $totalHours % 24;

        if ($wholeDays == 0) {
            return "{$hours}h";
        }

        return "{$wholeDays}d {$hours}h";
    }
}

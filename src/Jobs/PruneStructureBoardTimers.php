<?php

namespace StructureManager\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use StructureManager\Models\StructureManagerSettings;
use StructureManager\Models\Timer;

/**
 * Housekeeping for structure_manager_timers.
 *
 * Three-stage cleanup wired to the existing settings keys plus a special
 * fast-path for under_attack rows:
 *
 *   1. Fast-dismiss elapsed transient-event rows
 *      Effect: rows with event_type in (under_attack, entosis_in_progress)
 *              AND eve_time < now get dismissed_at = now() IMMEDIATELY
 *              (no grace hours).
 *      Why:    these event types have NO real future deadline in CCP's data
 *              — they're "happening now" signals where we set a synthetic
 *              eve_time at notification_timestamp + a short window:
 *                 under_attack       = +15 min (CCP auto-repair window)
 *                 entosis_in_progress= +60 min (~2 entosis cycles)
 *              Once the window elapses, the event is over (cycle completed
 *              or failed) and the row is stale. Standard 4h grace is too
 *              slow — operator wants the board clean within minutes.
 *
 *   2. Auto-dismiss other elapsed timers
 *      Setting: command_board_autodismiss_elapsed_hours (default 4)
 *      Effect: timers whose eve_time passed N hours ago AND haven't been
 *              dismissed yet get dismissed_at = now(). Removes them from
 *              the active board view but keeps the row for history.
 *      Why:    after a structure event resolves, operators don't want to
 *              keep manually clicking dismiss on every elapsed row.
 *              Doesn't apply to under_attack (stage 1 handles those).
 *
 *   3. Prune long-dismissed rows
 *      Setting: command_board_retention_days (default 30)
 *      Effect: rows where dismissed_at < (now - N days) AND eve_time has
 *              passed get permanently deleted.
 *      Why:    keep the table from growing unbounded. The Family B
 *              timer.* events are emitted at the time of the actual
 *              transitions; subscribers (Pings) maintain their own
 *              history of what happened. SM doesn't need to be the
 *              forever-archive.
 *
 * Active timers (eve_time in the future) are never touched — they stay
 * regardless of how old the row is.
 *
 * Scheduled every 5 minutes via ScheduleSeeder (was daily before the
 * under_attack fast-path landed; the under_attack 15-min auto-dismiss
 * requires sub-daily cadence to feel responsive). Manual entry point is
 * structure-manager:prune-structure-board-timers. Stage 3's retention
 * delete is cheap (bulk WHERE + DELETE; no-op when no rows match) so
 * running it every 5 minutes is wasteless.
 */
class PruneStructureBoardTimers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Bound below SeAT's queue retry_after default (960s). */
    public $timeout = 120;

    public $tries = 1;

    /** Unused while $tries is 1; there so raising it never retries straight away. */
    public $backoff = [60];

    /** Default for command_board_autodismiss_elapsed_hours when unset. */
    private const DEFAULT_AUTODISMISS_HOURS = 4;

    /** Default for command_board_retention_days when unset. */
    private const DEFAULT_RETENTION_DAYS = 30;

    public function handle(): void
    {
        $autodismissHours = (int) StructureManagerSettings::get(
            'command_board_autodismiss_elapsed_hours',
            self::DEFAULT_AUTODISMISS_HOURS
        );
        $retentionDays = (int) StructureManagerSettings::get(
            'command_board_retention_days',
            self::DEFAULT_RETENTION_DAYS
        );

        $now = Carbon::now();

        // ============================================================
        // Stage 0: re-time reinforce rows from SeAT's structure data
        // ============================================================
        // Runs first, so stage 2 never ages out a row this corrects.
        [$retimed, $restored] = $this->retimeReinforceRows($now);

        // ============================================================
        // Stage 1: FAST-DISMISS elapsed transient-event rows (no grace hours)
        // ============================================================
        //
        // Some event types have NO real future deadline in CCP's data — they're
        // "happening right now" signals where we set a synthetic eve_time at
        // notification time + a short window. Once that window elapses, the
        // event is over (whether the cycle completed or failed) and the row
        // is stale. Fast-dismiss them immediately on the next prune tick
        // instead of waiting for the standard auto-dismiss grace.
        //
        //   under_attack          — CCP's auto-repair window (15 min after the
        //                           last StructureUnderAttack notification)
        //   entosis_in_progress   — single-cycle entosis duration (~60 min
        //                           covers 1-2 cycles including interrupts)
        //
        // Eloquent iteration (not bulk update) so TimerObserver fires
        // structure_manager.timer.dismissed events for cross-plugin
        // subscribers — same observer semantics as the longer-grace stage 2.
        $fastDismissed = 0;
        Timer::query()
            ->whereNull('dismissed_at')
            ->whereIn('event_type', ['under_attack', 'entosis_in_progress'])
            ->where('eve_time', '<', $now)
            ->chunkById(200, function ($timers) use ($now, &$fastDismissed) {
                foreach ($timers as $timer) {
                    $timer->dismissed_at = $now;
                    $timer->save();
                    $fastDismissed++;
                }
            });
        // Maintain the legacy variable name for the log line to avoid
        // breaking grep patterns operators may have built around it.
        $underAttackDismissed = $fastDismissed;

        // ============================================================
        // Stage 2: auto-dismiss other elapsed timers older than N hours
        // ============================================================
        $autodismissed = 0;
        if ($autodismissHours > 0) {
            $autodismissCutoff = $now->copy()->subHours($autodismissHours);

            // Eloquent update to fire the observer (which fires
            // structure_manager.timer.dismissed events for subscribers).
            // Do this in chunks to avoid memory bloat on huge backlogs.
            //
            // Excludes the fast-dismiss event types (under_attack,
            // entosis_in_progress) — stage 1 above handles those on a
            // tighter (no-grace) cadence. Without this exclusion they'd
            // re-iterate here uselessly.
            //
            // Open-ended rows are excluded too. Their eve_time is when the
            // state began, so it is always in the past, and ageing them out
            // would clear a structure off the board while it is still
            // waiting. The deployment tracker dismisses them when the state
            // actually resolves.
            Timer::query()
                ->whereNull('dismissed_at')
                ->whereNotIn('event_type', array_merge(['under_attack', 'entosis_in_progress'], Timer::OPEN_ENDED_TYPES))
                ->where('eve_time', '<', $autodismissCutoff)
                ->chunkById(200, function ($timers) use ($now, &$autodismissed) {
                    foreach ($timers as $timer) {
                        $timer->dismissed_at = $now;
                        $timer->save();
                        $autodismissed++;
                    }
                });
        }

        // ============================================================
        // Stage 3: prune dismissed timers older than N days
        // ============================================================
        $pruned = 0;
        if ($retentionDays > 0) {
            $pruneCutoff = $now->copy()->subDays($retentionDays);

            // Permanently delete — these rows have been dismissed for at
            // least retentionDays AND their eve_time has passed (covered
            // by the dismissed filter; an active timer wouldn't be dismissed).
            // Direct delete (no observer events) — subscribers already saw
            // the .dismissed event when these were dismissed.
            $pruned = Timer::query()
                ->whereNotNull('dismissed_at')
                ->where('dismissed_at', '<', $pruneCutoff)
                ->where('eve_time', '<', $now)
                ->delete();
        }

        Log::info(
            "PruneStructureBoardTimers: re-timed {$retimed} reinforce timer(s) from SeAT's structure data " .
            "({$restored} put back on the board), " .
            "fast-dismissed {$fastDismissed} elapsed transient-event timer(s) " .
            "(under_attack / entosis_in_progress), " .
            "auto-dismissed {$autodismissed} other elapsed timer(s) (>{$autodismissHours}h past eve_time), " .
            "permanently deleted {$pruned} dismissed timer(s) (>{$retentionDays}d since dismissal)"
        );
    }

    /**
     * Bring each structure's latest shield or armor reinforce row into line
     * with corporation_structures.state_timer_end.
     *
     * A row written before SeAT refreshed the structure took the notification
     * time, looked elapsed at once, and stage 2 dismissed it days before the
     * fight. Once SeAT shows the structure in the matching reinforce state, its
     * timer is the real one. A row whose time was at or before its own creation
     * got the notification time, so if that dismissal was stage 2's doing and
     * the fight is still ahead, the row goes back on the board. Its reminder
     * latches are cleared either way, so the 24h, 6h and 1h reminders follow
     * the new time.
     *
     * @return array{0:int,1:int} rows re-timed, rows put back on the board
     */
    private function retimeReinforceRows(Carbon $now): array
    {
        $stateFor = [
            'reinforce_armor' => 'armor_reinforce',
            'reinforce_hull'  => 'hull_reinforce',
        ];

        // Latest row per structure and event type: an older one belongs to an
        // earlier reinforcement and keeps its time.
        $latestIds = Timer::query()
            ->whereIn('event_type', array_keys($stateFor))
            ->whereNotNull('structure_id')
            ->where('created_at', '>=', $now->copy()->subDays(14))
            ->selectRaw('MAX(id) as id')
            ->groupBy('structure_id', 'event_type')
            ->pluck('id');

        $retimed = 0;
        $restored = 0;

        foreach (Timer::whereIn('id', $latestIds)->get() as $timer) {
            try {
                $structure = DB::table('corporation_structures')
                    ->where('structure_id', $timer->structure_id)
                    ->first(['state', 'state_timer_end']);

                if (!$structure
                    || $structure->state !== $stateFor[$timer->event_type]
                    || !$structure->state_timer_end
                ) {
                    continue;
                }

                // Within five minutes is the same timer read from CCP's
                // rounded timeLeft. Moving it would clear the reminder latches
                // and send reminders already sent a second time.
                $timerEnd = Carbon::parse($structure->state_timer_end);
                if ($timerEnd->lte($timer->created_at)
                    || abs($timerEnd->getTimestamp() - $timer->eve_time->getTimestamp()) < 300
                ) {
                    continue;
                }

                // The dedup key includes eve_time; a row already holding this
                // time is the right one.
                $taken = Timer::where('source', $timer->source)
                    ->where('event_type', $timer->event_type)
                    ->where('structure_id', $timer->structure_id)
                    ->where('eve_time', $timerEnd)
                    ->where('id', '!=', $timer->id)
                    ->exists();
                if ($taken) {
                    continue;
                }

                $tookNotificationTime = $timer->eve_time->lte($timer->created_at);

                $timer->eve_time = $timerEnd;
                $timer->emitted_upcoming_24h_at = null;
                $timer->emitted_upcoming_6h_at = null;
                $timer->emitted_upcoming_1h_at = null;
                $timer->emitted_elapsed_at = null;

                if ($timer->dismissed_at !== null && $tookNotificationTime && $timerEnd->gt($now)) {
                    $timer->dismissed_at = null;
                    $restored++;
                }

                $timer->save();
                $retimed++;

                Log::info("PruneStructureBoardTimers: timer {$timer->id} ({$timer->event_type}, structure {$timer->structure_id}) re-timed to {$timerEnd->toDateTimeString()} from SeAT's structure data");
            } catch (\Throwable $e) {
                Log::warning("PruneStructureBoardTimers: could not re-time timer {$timer->id}: " . $e->getMessage());
            }
        }

        return [$retimed, $restored];
    }
}

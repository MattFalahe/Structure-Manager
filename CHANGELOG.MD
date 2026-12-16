# Changelog

Below is a summary of all major updates, improvements, and fixes made to **Structure Manager**.
Each version entry lists key changes for easier reference and upgrade planning.

---

## 🛠️ Version 2.0.5 — The Ecosystem Era: Changing Hands — *21 December 2026*

Follows a **newly deployed Upwell structure all the way to online** on the Structure Board, alerts when it starts waiting for its Quantum Core, and **reminds you until the core is in**.

- **Backwards compatible.** Three forward-only migrations: two seed the new `events.quantum_core` and `plugin.health` notification categories, the third adds a nullable `fuel_event_status` column to `structure_notification_status`. All additive and guarded, and nothing already stored is changed. No timer is reclassified and no permission anyone holds changes meaning.
- **Manager Core 1.2.2 or newer** if you use Manager Core. It is still optional. 1.2.2 is the first to register all ten event topics this release adds, and 1.2.1 the first that can tell which Structure Manager build is running. Older versions aren't tested against this release.
- **Two things to decide**, both asked for rather than guessed: which board events your corporation treats as sensitive, and whether other plugins should be held to this one's permissions. Until you answer the first, nothing is treated as sensitive and the board behaves as it did before; the second is off by default.
- **One thing to configure:** the Quantum Core category is not bound to a webhook, so nothing new reaches Discord until you bind it in the Notifications panel.

> When a structure went down, the Structure Board showed its 15 minute deployment timer and nothing after it. The structure then spends 24 hours anchoring and waits for its Quantum Core, vulnerable for as long as the core is missing, and nothing tracked either stage. EVE says when the wait begins but never when the core goes in, so each stage is now followed from both the notifications and SeAT's structure data.

### 🏗️ Deployment stages on the Structure Board

- A new structure moves through **Anchoring Started** (the deployment phase, counting down to its first vulnerable window), **Anchoring** (counting down to the core stage on EVE's own timer), **Awaiting Quantum Core** and **Onlining**, one row at a time, and leaves the board once it is online.
- **Awaiting Quantum Core** counts up rather than down, is never aged off the board, and comes back if it is dismissed while the structure is still waiting. Dismissing it never silences the reminder either.
- The stages come from SeAT's structure data through a new `structure-manager:track-deployments` job every five minutes, so they work without Manager Core. With Manager Core, the notifications make them land within minutes.
- Stage rows are ordinary board timers, so with Manager Core they reach SeAT Broadcast's calendar and its pre-timer pings like any other.

### 💎 Quantum Core alerts and reminders (`events.quantum_core`)

- When anchoring ends, EVE sends `StructureOnline`, even though the structure is not online yet. It now raises an **Awaiting Quantum Core** alert that names the exact core the structure needs and pings the role set on the category.
- While the structure waits, a **reminder** goes out every 30 minutes. The interval is under Settings, Structure Events, from 5 to 240 minutes.
- EVE sends nothing when a core is installed. The first sign is the structure reaching full power, once onlining has finished and a service is online, or SeAT showing it onlining. When I tested it, a core installed straight away took 23 minutes to be confirmed that way, which is why the default is 30. A shorter interval can send one reminder after the core is already in, and the reminder says so.

### ⛽ Fuel costs for other plugins (`structure-manager:fuel.estimate`)

- With Manager Core installed, another plugin can ask what a structure it is only planning would burn: a structure type, the service modules it would run and a number of hours. The answer is the fuel blocks and Magmatic Gas, and their cost at the Fuel Economics page's own prices, fuel blocks at the cheapest of the four.
- Mining Manager's Extraction Simulator uses it to set a refinery's Moon Drill and a Metenox's fuel against what each would earn.
- When a price is missing, or the Economics integration is set to Disabled, the amounts still come back but no ISK total does, so a cost is never quietly left out.

### 🤫 You choose what counts as sensitive

- **View Sensitive Timers now gates something.** It has been in SeAT's role editor since v2.0.0, and its description promised that anchoring and unanchoring timers were hidden from anyone who did not hold it. Nothing ever read it. It works now.
- **What counts as sensitive is yours to set**, under Settings > Structure Board. Every board event is listed with a line on what it gives away, because that is the thing you are judging: an anchoring timer says where you are expanding and when the structure is cheapest to kill, while a reinforce timer says only what the people shooting it already set. Tick what your corporation treats as secret.
- A ticked event shows only to holders of **View Sensitive Timers**, to anyone matching the role set on an individual timer, and to board admins. The corporation gate is untouched, and dismissing or deleting a timer is unaffected.
- **Nothing is sensitive until you decide**, so the board behaves exactly as it did before this release. Admins get a reminder on the Structure Board asking them to decide, which clears as soon as they save, including saving an empty list. That reminder cannot be dismissed, because the plugin notifies rather than letting an alert be waved away.
- The boxes start on my recommendation, the deployment and removal events, and it is only a recommendation. A wormhole group and a sov-holding alliance genuinely disagree about whether "a structure is anchoring" is a secret at all, which is why this is a question rather than a verdict.
- Your choice is the same list other plugins are held to when the switch below is on.

### 🩺 Plugin Health

- **A new `plugin.health` notification category**, in a group of its own in the Notifications panel, for the plugin reporting on itself rather than on EVE. An admin wants it; a fleet channel does not.
- It carries what the install is waiting on and anything that quietly cannot work: an enabled category bound to no webhook, no webhook configured at all, pre-timer reminders switched on without Manager Core. An enabled category bound to nothing is the quietest failure here, because everything looks configured and no message is ever sent.
- **Sent when the list changes, then weekly while anything is still outstanding**, and once more as an all-clear when everything has been dealt with. That is deduplication, not suppression: there is no mute, no snooze and no acknowledge, and nothing is ever dropped.
- Not auto-bound, like every other category, so bind it in the Notifications panel to receive it. The Structure Board reminder above does not wait for a binding.
- `structure-manager:plugin-health --show` prints the list without sending anything. It also runs daily on its own.
- **Structure Manager announces itself to Manager Core**, which does the cross-plugin half of this. With Manager Core 1.2.1 or newer, its Diagnostics shows which version is installed and when it last checked in, and its Watchdog warns if Structure Manager stops loading or a link to it breaks. With an older Manager Core nothing is sent.

### 🔐 Your permissions, honoured by other plugins

- With Manager Core installed, every Structure Board timer goes out on the event bus, and SeAT Broadcast lists it on its **FC Opportunities** board. It honours the corporation and role gate on each timer, but it gates its own page with its own permission, so an FC who cannot open the Structure Board here could still read its timers there.
- **Settings > Structure Board** is a new section holding one switch: **Require Structure Manager permissions in other plugins**. With it on, each published timer carries what a viewer must hold, and a plugin showing that timer checks for it: **View Structure Board**, plus **View Sensitive Timers** on an event you have marked sensitive.
- **Off by default**, because switching it on can take rows off an FC's board in another plugin. Give the SeAT role your FCs are in View Structure Board first, then switch it on.
- A timer carrying its own role gate needs View Structure Board alone. The role gate already holds it to that role, which is the same rule the board itself applies.
- Nothing about this plugin's own pages changes either way, and nothing already published is rewritten. A timer picks the requirement up the next time it changes or crosses a reminder stage, so another plugin's board settles within a day rather than the moment you save.
- Takes effect in SeAT Broadcast 2.0.2 and later. An older version, and any plugin not yet updated for this, carries on as it does today.

### 🤝 Transfers reach other plugins (`structure.alert.transferred`)

- With Manager Core installed, an **Ownership Transferred** notification now goes out on the event bus as `structure.alert.transferred`, with the old and new owner, the director who made the transfer and the moment it happened.
- Every director of both corporations gets a copy of the notification, so the event is keyed on the structure and the moment, and one copy goes out per transfer.
- From its 3.0.2, Mining Manager uses it to close the extractions it would otherwise keep waiting on, and to tax the mining done at the refinery up to the transfer.
- Manager Core 1.2.2 is the first to list it among its topics.

### 🧩 Plugins & Ecosystem in Help

- **A new Plugins & Ecosystem page** lists every plugin Structure Manager works with, crucial and optional, and whether this server has each one, checked when the page opens: Manager Core, Mining Manager, SeAT Broadcast, HR Manager, Buyback Manager and SeAT Connector.
- **The Overview lists what needs another plugin** under Key Features, each in a box of its own, where the other plugins in the suite show theirs. A box turns red while a crucial plugin is missing and yellow while an optional one is, and says what it needs.
- **Help and the README say how to support my work.** I'm an EVE Online Partner, and Help's Overview and the README have my creator code for the EVE Online store.

### 🐛 Fixes

- **Anchoring Started always read "0m remaining".** The time left was worked out backwards, so anything still in the future came out negative and was clamped to zero. Unanchoring Started had the same fault.
- **Anchoring Started called the deployment phase "Anchoring Completes".** The 15 minutes it carries is deployment, after which the structure is vulnerable for 15 minutes while anchoring runs. It now reads **Deployment Ends**, and the vulnerability window is shown as clock times.
- **The first full power after a deployment read "High Power Restored".** It now reads **Went into High Power**. Restored is kept for a structure that lost power and got it back.
- **A structure transferred to another corporation was reported as destroyed.** When a structure leaves SeAT's structure list without a destruction notice, it was counted as a kill if its last state was a combat state, and that list included `shield_vulnerable`, the state of every healthy online structure. So handing a refinery to another corporation raised `structure.alert.destroyed` about 30 minutes later, and Mining Manager posted Moon Chunk Destroyed for its extraction. `shield_vulnerable` no longer counts, and a structure with an Ownership Transferred row on the Structure Board is recorded as transferred whatever its last state.
- **A shield or armor reinforce timer could vanish from the Structure Board days before the fight.** The board row took its time from SeAT's structure data, and with Manager Core's fast poll the notification usually arrives before SeAT has refreshed that, so the row got the notification's own time instead. It looked elapsed straight away, was aged off the board four hours later, and its 24h, 6h and 1h reminders never went out. The board row, the Discord embed and the event now read the timer from the notification itself when SeAT has nothing newer, exact to the second. A row that already took the wrong time is corrected once SeAT shows the timer, and put back on the board if the fight is still ahead, with its reminders.
- **The Help search only looked in the section that was open.** It now searches every section. What's New and Recent updates on the Help page are also readable on a light SeAT theme.
- **Elapsed timers on the Structure Board never faded.** The row carried two `class` attributes, and browsers ignore the second one.
- **The fuel jobs could deadlock on the Structure Board.** Several jobs write the board in the same minute, and two habits made it far busier than it needs to be. The POS job rewrote every tower's row on every poll, because the expiry was counted from now, which also made the time on the board creep later between readings. And recovered rows were dismissed with bulk updates that locked every active row on the board, once per healthy structure on every run. The expiry now counts from when the reading was taken, dismissals touch only the rows they change, a deadlock is retried instead of failing the job, and a failed board write no longer holds up the fuel alerts after it. Both fuel jobs also gain the overlap guard the trackers got in 2.0.4.
- **Fuel recovery now tells subscribers.** Those bulk updates also skipped the `structure_manager.timer.dismissed` event, so a SeAT Broadcast calendar kept showing a fuel timer after the structure was refuelled. It now fires.
- **Mining Manager never heard about low fuel on a structure with no fuel webhook.** `structure.alert.fuel_critical` only went out alongside Structure Manager's own Discord fuel alert, so it needed a webhook bound to Fuel or Magmatic Gas for that corporation, and the alert's repeat interval decided when it went again. A refinery with nothing bound never raised Mining Manager's Extraction at Risk for fuel, and `fuel_recovered` had the same dependency. Both now follow the fuel itself, whatever is bound, even with both fuel categories switched off: `fuel_critical` goes out once each time a structure drops below 7 days, and `fuel_recovered` once a structure that sent one is refuelled to 14 days or more. They no longer repeat with each critical reminder or the final alert, so HR Manager's Structure Health counts each drop once. Your own fuel alerts are unchanged. Diagnostics counts the structures still owed a `fuel_recovered`, and no longer says that switching ESI detection off stops the fuel events.
- **Sovereignty and Services Offline never pinged their role.** Both were split out of the attack and fuel categories without being added to the list of categories allowed to mention, so a role set on either was silently ignored. They ping like any other alert now. Lifecycle still never pings, since its alerts are informational.
- **The Routing Map promised pings that never came.** It showed the role every binding resolves to, whether or not that category ever mentions it. It now says when a category actually pings: critical and final alerts only for fuel, only on reinforcement for POS state changes, never for lifecycle.
- **Cyno reagent alerts repeated every ten minutes.** The reagent's board row was meant to be the latch, so that an alert goes out only when the status changes, but nothing ever read it. A structure short of Liquid Ozone or Strontium posted on every poll, critical ones with a ping. It now alerts on a change of status only. On the board the row becomes **Cyno Reagents Low**, which counts up from when the reagent was first seen low and stays until it is refilled, instead of being rewritten every poll to keep it from ageing off.
- **Metenox expiries no longer creep.** A Metenox's board time, and the expiry it publishes to other plugins, were counted from now on every poll. They now count from when SeAT's fuel and gas figures last changed.
- **A Metenox could raise a false CRITICAL with fuel and gas both at 0.** SeAT refreshes a corporation's assets once for every Director token it holds, and when two of those refreshes overlap, the later one deletes rows the earlier one has just written. A later refresh puts them back, but until then the fuel bay reads empty. The check added in 2.0.2 only caught one resource at 0 while the other still had fuel, so both at 0 got through, wrote a zero row to the fuel history and alerted. A Metenox whose fuel blocks read 0 while SeAT's fuel expiry is still more than 12 hours away is now skipped by the hourly snapshot, the 10 minute alert check and Critical Alerts, the same check Upwell structures already had. A bay that really runs dry still alerts, once SeAT's next structure refresh moves the expiry. Once a Metenox's expiry is past and a snapshot after it still found fuel, SeAT is no longer updating that expiry and it can vouch for nothing, so the alert check holds fuel or gas at 0 for 90 minutes before raising it, the same as the cyno reagents. Zero rows already in your history stay as they are. Thanks to instancius for the report ([#18](https://github.com/MattFalahe/Structure-Manager/issues/18)).
- **Fuel history skipped about one hour in four.** A snapshot was only taken once a full hour had passed since the last one, and the hourly job can reach a structure a second earlier than it did the hour before, so that hour was skipped and the next row came two hours later. It now takes one after 55 minutes. Fuel rates always used the real time between rows, so no figure was wrong, but Recent Fuel Records and the chart had gaps.
- **A structure that had run dry read as if it still had fuel.** Its time left was worked out without a sign, so a structure three days dry came out the same as one with three days left. Its detail page showed "3d 0h remaining" in green, with fuel blocks still to burn under Fuel Projections. The hourly fuel job read the same three days, took the empty fuel bay for rows SeAT had lost in an asset refresh, skipped the snapshot and logged a warning about it every hour until the structure was refuelled. A dry structure now shows **Out of fuel for 3d 0h** in red. Its fuel history records the reading where it ran dry, then waits for the bay or SeAT's expiry to move instead of writing the same reading every hour. That also stops a dry Metenox, or any structure whose corporation SeAT has stopped refreshing, adding a row an hour for as long as SeAT keeps its old expiry. Past the expiry, SeAT's figure can no longer tell a bay that really emptied from rows lost in an asset refresh, so a bay that held fuel after the expiry and then reads 0 is held for 90 minutes before it is recorded, the same as the cyno reagent alerts. Discord fuel alerts already handled this and are unchanged.
- **A cyno module that ran out of reagent never alerted while its structure had fuel.** A Pharolux reading 0 Liquid Ozone, or a Tenebrex reading 0 Strontium, was skipped whenever SeAT's fuel expiry was more than 12 hours away, in case the 0 was only rows SeAT had lost in an asset refresh. For fuel blocks that only holds an alert until the expiry catches up, but nothing SeAT stores ever shows a reagent running out, so the skip never ended. The alert is now held while the 0 is new and sent once it has lasted 90 minutes. Rows SeAT loses come back on the corporation's next refresh, which comes at least hourly.
- **Fuel a tenant keeps in your structure was counted as yours, then written off, every other hour.** When another corporation rents an office in one of your structures, the reserve tracker added its fuel to yours, and the check for fuel moved out looked only at your corporation's assets. It recorded the fuel as gone, the next run recorded it back, and so on, so that structure's reserves rose and fell all day and the tenant's fuel never showed as that corporation's own external reserve. Each corporation's fuel is now recorded under that corporation, and the structure still counts the tenant's in what is staged there. Rows already written stay as they are. The first run after you upgrade records one last move out under your corporation for each of those hangars, which can show on Fuel Withdrawals.
- **A binding could not say "no ping".** A blank role on a binding falls back to the category default and then to the webhook's legacy role, so a webhook with a legacy role pinged in every category bound to it, wanted or not. A binding or a category can now be set to `none`, with the new bell button beside the role field. It wins its tier like a role does and mentions no one. Typing `none` used to half-work by accident, rejected as a malformed mention with a warning logged on every alert; it is now a recognised setting, shown as **No ping** in the panel and the Routing Map.
- **Magmatic Gas never delivered anything.** The category has been there since v2, but every Metenox alert went out under Fuel and nothing read its bindings. A Metenox whose gas runs out before its fuel blocks now alerts under Magmatic Gas when that category is bound, and under Fuel when it is not, so an install that never bound it sees no change. Turning Fuel off no longer stops the gas alerts, or the cyno reagent pass, which has its own category and was being skipped along with it.
- **Four dialogs could lock the page.** Fuel Consumption Analysis on the dashboard, the webhook editor and Pick Discord Role in Settings, and Add Manual Op Timer on the Command Board opened inside the page's content area. On some installs that left the dialog under its own backdrop, so the page greyed out and nothing could be clicked. They now open at the top of the page, like the rest of the plugin's dialogs, and look the same as before.
- **Pick Discord Role put role names into the page as markup.** A role name is whatever someone with Manage Roles on your Discord typed, and the picker wrote it into the page as it was, so a name containing HTML ran as HTML for whoever opened the picker. Names now show as text. Narrowing the list to one source also hid a role that was in two sources, and the count beside each source left it out. Both now include it.
- **Sov hub reminders were titled "Unknown Structure".** SeAT keeps no name for a sovereignty hub, or for any structure it has no record of, so a pre-timer reminder for one had nothing to put in its title. It now says what the structure is and which system it is in.
- **Diagnostics called two valid detection modes an error.** Settings Health only accepted `auto` for `esi_detection_mode`, so an install set to `seat_native` or `off` showed red. All three pass now, and the legacy `esi_polling_enabled` row says it is only read while the mode is unset.
- **Webhook Delivery Health named categories that do not exist.** Pre-timer reminders, in-game structure alerts and POS fuel alerts recorded their own internal labels, such as `attack` or `pos.fuel_charter`, so a webhook's last failure could point at a category you would not find in the Notifications panel. They now record the category the alert was bound under.
- **The Test Notification Lab could show a notification as pending for good.** With Manager Core installed, one that Manager Core skipped as too old, or whose handler failed, never counted as dispatched, so the Lab kept waiting on it. It now reads what Manager Core recorded for each notification and shows **failed** or **too old**, with the reason.
- **Help's cross-plugin event table** said `structure.alert.anchoring_started` carries the anchoring completion, about 24 hours out. For your own drop it is the end of the 15 minute deployment, and the table now says so. Nothing in the event itself changed.
- The Test Notification Lab can inject `StructureOnline`, and its `StructureAnchoring` now carries the real 15 minute deployment phase instead of 24 hours.

### 🚀 Upgrade

If you use Manager Core, update it to 1.2.2 first. Then pull and restart the stack as usual. The migrations and the two new schedule entries apply themselves on restart. Then bind a webhook to **Quantum Core** in the Notifications panel if you want the alerts and reminders, and to **Plugin Health** if you want the plugin to tell you when it needs something.

**Admins will see a reminder on the Structure Board asking which events are sensitive.** Nothing is hidden until you answer, so there is no rush and no surprise, and saving an empty list is a valid answer that clears the reminder. Decide before switching on "Require Structure Manager permissions in other plugins", because the two share the same list.

**With Mining Manager installed, a refinery that is already low on fuel can raise Extraction at Risk straight away.** One below 7 days with an extraction running is reported on the first run after the upgrade, unless Mining Manager has already warned about that extraction.

**Check Sovereignty and Services Offline in the Routing Map before you upgrade.** Any role that reaches them starts pinging, including a webhook's legacy role that a binding falls back to. Sovereignty covers every entosis capture start, which can run to dozens a day during a campaign. If that is more than you want, set the binding to **No ping** after upgrading.

ESI User-Agent bumps to `SeAT-StructureManager/2.0.5` per CCP's third-party developer guidelines.

---

## 🛠️ Version 2.0.4 — *September 2026*

Fixes **POS fuel tracking timing out** on installs with a lot of towers, stops the POS tables growing without bound, and **corrects the fuel figures for faction and officer control towers**, which were overstating how long those towers would last.

- **Backwards compatible.** Two forward-only migrations run on container restart: one adds missing indexes, one seeds the new `pos.attack` notification category. Both are additive and guarded on whether they have already been applied, so a part-migrated install upgrades cleanly. No table is renamed, dropped or changed in type.
- **Nothing to configure**, with two exceptions worth knowing about: the two POS alert categories below need a webhook bound before they will reach you, and retention defaults have changed.
- **Read the fuel-figures section before upgrading if you run faction or officer towers.** Their days-remaining drops by 11 to 25% the moment this lands.

> The POS tracker was writing a database row for every fuel stack, for every tower, every 10 minutes, whether or not anything had moved. On a 28-POS install that is roughly 36,000 rows a day and a 3-million-row table, and the job then spent its whole run searching that table for the row it wrote 10 minutes earlier. Past a certain size it stopped finishing inside its 10-minute window, and because nothing prevented a second copy starting, the copies stacked up until they timed out. The Upwell structure tracker has written on change only since v2.0.0; this brings POS tracking in line with it.

### 🐛 Fixes

- **POS reserves are written only when they change.** A row is now created when a tuple is new, when the quantity has actually moved, or once every 24 hours as a heartbeat, matching what `TrackFuelConsumption` already does for Upwell structures. Steady-state write volume on a 28-POS install drops from about 36,000 rows a day to under 300, a 99% reduction, with no change to what the data means.
- **Reserve stacks are aggregated per location.** A hangar holding the same fuel type in several stacks previously wrote one row per stack, so the "latest row" for that location reported whichever stack was written last instead of the total held there. Stacks are now summed per (location, resource), with the per-division breakdown kept in metadata.
- **Depleted POS reserves are now recorded.** When stock was moved out of a hangar completely the asset row simply disappeared, so no row was written and the last known positive quantity was reported forever. A zero row is now written instead, which is the same reconciliation the Upwell path has had since v2.0.0. The reserves must be missing on two consecutive polls before the zero is committed: SeAT refreshes `corporation_assets` by upserting on `item_id` and then sweeping any row it did not restamp, outside a transaction, and EVE changes an item's ID whenever a stack is moved, split or merged. A single poll seeing reserves missing is therefore not evidence that anything moved. This is the same absence guard `TrackFuelConsumption` has carried since v2.0.2.

  POS fuel bay readings are not affected by any of this, because they come from `corporation_starbase_fuels`, which SeAT upserts on the stable `(corporation, starbase, type)` key and only prunes for towers that no longer exist.
- **A fuel reading that cannot be consumption is confirmed before it counts.** A tower's blocks per hour comes from the plugin's own rate registry. EVE deducts a whole hour's fuel in one tick rather than burning smoothly, so the budget for any poll window is the elapsed hours plus one more tick, and a drop more than three times that is not consumption. The "5000 blocks to zero in ten minutes" shape is either a real withdrawal or a bad read, and one poll cannot tell those apart. The reading is now held back one poll and the next one decides: still gone means it was real and it is recorded, back to normal means it was a bad read and it never reaches the consumption chart or the alert. Nothing is suppressed, a genuine withdrawal simply alerts 10 minutes later than it used to. Towers the registry has no rate for are exempt, since there is nothing to compare against.
- **Tower readings are written only when something moved.** A tower draws a whole cycle at the top of the hour rather than burning smoothly, and SeAT refreshes its fuel figures on a comparable cadence, so a 10-minute poll was re-reading the same three quantities several times for every time one of them actually changed. Measured across a week on a live tower: 515 rows carrying 66 distinct fuel readings. A row is now written when the fuel, strontium, charter count or state differs from the last one, or once a day regardless so a tower that sits untouched still proves it was being watched. That takes an online tower from 144 rows a day to about 24.

  **Nothing is detected any later.** The poll still runs every 10 minutes and every reading still goes through the same checks, including the withdrawal guard. Only the duplicate row is skipped. The one measurable difference is that the guard's tolerance scales with the gap since the last reading, so it now takes a drop of roughly 96 blocks rather than 56 on a medium hull to be questioned, which is still a fraction of any real theft.
- **Offline towers are no longer polled every 10 minutes.** A tower that is offline, onlining, unanchoring or unanchored burns nothing, so re-recording its fuel 144 times a day added a flat tail to the consumption chart that was not real data. The state change itself is recorded once, so the history still shows when the tower went down, and then it goes quiet until it comes back. **Reinforced towers are still tracked**, because that is exactly when strontium is burning and the reinforcement timer matters most. Fuel quantities on the transition row are carried over from the last good reading rather than zeroed, so going offline does not read as a withdrawal.

  **An offline tower can still be shot, and this does not hide that.** ESI does not report a tower's shield, armor or hull at all, so polling never could see damage, on an online tower either. The only thing that tells you a tower is being attacked is the `pos.attack` notification, and that fires whatever state the tower is in. An offline tower has no reinforcement mode, so it takes damage until it dies rather than starting a timer, which is also why no strontium is consumed. If it does die, it disappears from the corporation starbase list and gets recorded as unanchored.
- **Tracking jobs can no longer overlap.** `allow_overlap = false` on a schedule only guards the console command, which dispatches the job and returns in milliseconds, so a slow run just accumulated concurrent jobs on the same tables. Both `TrackPosesFuel` and `TrackFuelConsumption` now carry a `WithoutOverlapping` guard that drops the duplicate; the next scheduled run is the retry.
- **One reserve scan per corporation instead of one per tower.** POSes have no hangars, so the reserve query is identical for every tower in a corp. It ran once per tower regardless.

### 🔥 Fuel figures for faction and officer towers were wrong

> **Read this before upgrading if you run faction or officer control towers.** Their days-remaining figures drop by 11 to 25% the moment this lands, because they were overstated. A tower that was already past its alert threshold but reading above it will alert on the first run after upgrade. That is the correct alert finally arriving, not a new problem. T1 towers are completely unaffected.

- **The faction fuel bonus was applied twice.** `invControlTowerResources` already stores the bonused per-cycle amount: 40 / 36 / 32 blocks for a large T1 / faction / officer hull, which is exactly what the in-game Processes tab shows as "Quantity (per cycle)". The rate was being read from there and then multiplied by the bonus again, so an officer Large burned 25.6 in the plugin's arithmetic instead of 32. Understating the burn overstates days remaining, which pushed low-fuel alerts late by up to a day and a half. Verified three ways: against the SDE ladder across all 42 towers, against 10 hours of observed consumption on a live tower (16.03 blocks/hour where the plugin claimed 12.8), and against the game client itself.
- **Fuel and strontium now count whole cycles.** A tower draws a complete cycle's worth or nothing, so a remainder too small to buy the next cycle is stranded and no longer counts as a fraction of an hour. 184 blocks at 16 per cycle is 11 hours with 8 blocks left over, matching the client exactly. For strontium this also restores an alert: 1300 units at 200 per cycle used to read 6.5 hours and clear a 6-hour critical threshold, when the real figure is 6 hours and critical.
- **Discord alerts no longer report "0h" for a tower that still has an hour.** Remaining time was formatted by flooring the fractional part of a day, and since days are stored to two decimal places one hour round-trips as 0.04, which floors to zero. A final alert for a tower holding a full cycle read `Current: 24 blocks ... Remaining: 0h`. The embed now recovers whole hours the same way the detail page does.
- **The POS detail page now shows the upper bound too.** A tower is always part way through a cycle it has already paid for, so the real time to offline is between the displayed figure and one hour more. The headline number matches the game and drives alerts; `up to 12h` sits beneath it so that extra hour stops being invisible.
- **Every tower's rates are now written down explicitly.** `TypeIdRegistry::POS_TOWERS` carries `fuel_per_cycle` and `strontium_per_cycle` for all 42 variants, verified against the SDE. The SDE stays authoritative at runtime, but strontium previously had **no fallback at all**, so a missing or partial SDE import left the reinforcement timer blank with nothing to fall back on.
- **The Critical Alerts page and Fuel Economics kept a second copy of the rate.** Both read their POS figures through a different method to the one the detail page uses, and that one still applied the bonus twice. So the two pages disagreed: a Domination Medium's detail page read 16 blocks an hour while Critical Alerts quoted 2,150 blocks a week and 9,216 for 30 days, which are the right numbers for 12.8. The correct figures are 2,688 and 11,520. Fuel Economics was costing POS fuel off the same low rate, so every tower's weekly and monthly ISK, and the totals built from them, were a fifth under. Both now take the rate from the same place as the detail page, and all three agree for every tower in the registry.
- **The Critical Alerts countdown was up to an hour out.** Remaining time reached the page as days rounded to one decimal place, which the browser then turned back into days and hours. 143 hours is 5.96 days, rounds to 6.0 and displayed as `6d 0h` next to a detail page correctly reading `5d 23h`. It erred in the unsafe direction too: a tower with one hour left read `0d 0h`, and 23 hours read `1d 0h`. Whole hours are now sent as hours.

### ⚡ Performance

- **New indexes** on the reserve and history tables. The tracking jobs look up the newest row for a (tower or structure, location, resource) tuple, and no index covered that shape, so MySQL scanned every row the tower had ever written and sorted the result. Retention deletes filter on a bare `created_at`, which no index led on either.
- **Retention pruning moved out of the tracking jobs.** Both jobs ran two unindexed full-table deletes on every poll, duplicating work `structure-manager:cleanup-history` already does nightly. Pruning now happens only in that command, in bounded chunks with a per-table time budget so a large backlog drains across runs instead of holding one long transaction.
- `structure-manager:cleanup-history` gains `--reserve-days`, `--pos-reserve-days` and `--consumption-days`, plus `--chunk` and `--budget`.
- **Retention now matches what each table is for.** The per-poll tables (fuel history and reserves) settle on 60 days for both Upwell and POS. Nothing reads them further back than 30: the detail charts and refuel history look back 30 days, withdrawal forensics 7. Upwell and POS being on the same span also fixes the Fuel Economics "offline days" column, which walks both tables and used to cover 180 days of Upwell history against 90 of POS on the same row.

  **Daily consumption totals go the other way, up to a year.** They are one row per structure per day, and they are what the Fuel Economics trend chart and its ISK columns are built from. That page offers a 365-day window and fills any day it has no row for with zero, so a tower with pruned history read as having cost nothing rather than as having no data. The default 180-day view was doing this to every POS beyond day 90. A year of these rows is a few thousand.
- **Daily consumption is pruned on the day it describes.** Both tables index `date` and were being pruned on `created_at`, which is neither indexed nor the right measure: a row written late for an earlier day was kept on its write time. Old processed ESI notifications likewise now range on the indexed `timestamp` instead of an unindexed `created_at`.
- **New index for the "newest row per tower" lookup.** Two jobs run `MAX(id) ... GROUP BY starbase_id` every 10 minutes, and the existing index put `created_at` between the grouped column and the aggregated one, which blocks MariaDB's loose index scan. On a real install that meant reading 190,000 rows per call instead of one seek per tower.

### ⚔️ POS under-attack alerts (`pos.attack`)

A new notification category, driven by EVE's own `TowerAlertMsg` rather than by polling tower state.

- **The alert arrives while the attack is still happening.** It carries the shield, armor and hull percentages at the moment of the attack and the attacking pilot, corporation and alliance. Severity follows the damage: shields alone warns, armor means the shield layer is gone, hull means the tower is at real risk.
- **This matters because nothing else is timely.** Measured during a deliberate attack on a live tower: the notification landed immediately, while every SeAT corporation table was around an hour behind. A two-hour reinforcement timer can start and finish inside that window, so tower state on the POS pages can lag well behind a fight in progress. The alert says so on its face.
- The tower is resolved from the moon it is anchored on and its type, since the notification carries no starbase id. One attack reaches every character in the corporation with the roles for it, so the alert is de-duplicated to one per attack.
- EVE's hourly `TowerResourceAlertMsg` fuel spam is **deliberately not consumed**. The plugin's own fuel ladder exists to replace it.

### 🔔 POS state alerts (`pos.lifecycle`)

The `pos.lifecycle` category has existed since v2.0.0, described as "POS state changes (online, offline, reinforced)", and nothing ever published to it. A webhook bound to it received silence. It works now.

- **A tower entering reinforced raises a critical alert with a role mention.** A tower does not reinforce on its own, so that transition means it is being shot and a timer is running. It is the only state that pings; the rest would be noise as mentions.
- Going **offline**, **unanchored**, back **online**, and the transient **onlining** / **unanchoring** states all notify at their own severity, so routing stays the operator's choice.
- State is read from `corporation_starbases` for **every** tower on each 10-minute poll, not just the online ones the fuel pass looks at, because a tower dropping offline is exactly the transition the fuel pass can no longer see.
- The previous state is remembered in cache rather than inferred from history, since history is deliberately quiet while a tower sits offline. A tower seen for the first time is recorded silently, so upgrading does not alert on every tower at once.
- **Transitions are logged whether or not a webhook is bound**, so an operator with no routing configured can still see them.

This is polling, so detection lands within one 10-minute cycle and it only sees a state the tower actually reached. An attack that never reinforces the tower produces no state change, and so nothing in this category. That gap is exactly what `pos.attack` above covers: it reads EVE's own notification instead of tower state, and it fires whatever state the tower is in.

### 🩺 Diagnostics and documentation

- **A POS state tracking group** on the Data Integrity tab: a breakdown of what state every tower is in, the most recent towers to leave the online/reinforced pair, and a check for the one silent failure worth catching — towers present and the category enabled, but no webhook bound to `pos.lifecycle`, so state changes are detected and go nowhere.
- **POS coverage now asks whether tracking is alive, not how many rows it wrote.** The check expected 144 snapshots a day per tower, which stopped being a meaningful target once readings are written on change: the count follows how often the tower's fuel actually moved. It now reports how stale each online tower's newest row is, and warns only when one has written nothing for over a day, which is the point at which the daily heartbeat has been missed and tracking really has stopped. Towers that are simply quiet because the SeAT fuel refresh is lagging are noted separately rather than flagged.
- **Help documents the fuel rates properly.** The consumption table listed only tech 1 figures, so an operator with a Domination Medium read "20 blocks/hour" and then saw the plugin report 16. It now carries all three tiers across all three hulls, with the strontium and charter figures and the note that the faction discount is fuel-only. New sections cover whole-cycle accounting, the `pos.lifecycle` alerts, and `compact-history`.
- **Three new FAQ entries** for the questions this release will generate: why a faction tower suddenly shows less time, why 11.5 hours displays as 11h, and why offline towers stopped recording history.

### 🗼 Telling towers apart

- **POSes are now listed by name in Fuel Economics.** The structure column read `Domination Control Tower Medium in 3AE-CP`, which is the same text as the Type column beside it, so three towers in one system were indistinguishable. It now reads `3AE-CP - Cote d Or`, using the name you gave the tower in the corp hangar. A tower you have not named falls back to its moon, which is just as unique.

### 🧹 Clearing out what the old tracking left behind

Between the write-on-change fix and the offline-tower gate, most of what these tables hold is rows the plugin would no longer write. Measured on two real installs:

| | Reserves | History | Total |
|---|---|---|---|
| Test install | 252,852 → 12,792 | 16,736 → 5,194 | **269,588 → 17,986** |
| Production install | 1,499,054 → 43,209 | 197,932 → 27,410 | **1,696,986 → 70,619** |

- **`structure-manager:compact-history`** removes them. It is a **dry run by default**, printing what it would delete so you can look before committing, and only acts with `--force`. Work is chunked with a per-table time budget and is resumable, so a large install can drain in stages rather than in one long transaction.
- **Nothing is guessed at.** The old code labelled its own redundant rows: an unchanged poll stored `quantity_change = 0`, a real movement stored non-zero, a first sighting stored NULL. Refuel and withdrawal history is excluded, the newest row for every tuple is protected by a 7-day floor, and for towers the newest row is always kept whatever its state, so the record of when a tower went offline survives.
- **This is deliberately not a migration.** Migrations run unattended on every container restart, and a million-row delete during boot turns an upgrade into an outage.
- **Doing nothing also works.** Retention pruning is plain "older than N days, delete", and with the new `created_at` indexes it finally keeps up. Everything the old tracking wrote ages out of the retention window on its own, so the backlog clears whether or not anyone runs the command. Running it just means not waiting for the clock.

### 🚀 Upgrade

Two forward-only migrations run on container restart. The first adds the missing indexes, each one created only if absent, so operators who already added the reserve lookup index by hand are unaffected. The second seeds the `pos.attack` notification category, enabled but bound to nothing.

**Bind the two POS alert categories** in the Notifications panel if you want them: `pos.attack` is new, and `pos.lifecycle` has existed since v2 but never published until now. Neither is auto-bound, so both are silent until you bind a webhook.

**Retention defaults changed.** Fuel history and reserves drop to 60 days for both structure types, and the daily consumption totals behind the cost projections rise to a year. Override any of them on `cleanup-history` if your install needs different windows.

Installs carrying a large POS reserve backlog should expect that restart to take longer than usual while the index is built, and the first few nightly `cleanup-history` runs to spend their full time budget clearing rows that are already past retention. Everything still inside the retention window is left alone and ages out normally, or goes immediately with `compact-history --force`.

ESI User-Agent bumps to `SeAT-StructureManager/2.0.4` per CCP's third-party developer guidelines.

---

## ✅ Version 2.0.3 — *June 2026*

Adds **Structure Compliance** — a new page that checks every Upwell structure your corp owns against the recommended fit (rigs + service modules) your alliance defines per structure type and security band. Structure Manager also becomes the OWNER of structure-compliance data for the plugin family: it exposes the report to other plugins (HR Manager) through a Manager Core PluginBridge capability and publishes a change event on the EventBus.

> Think of it as a fit-check for your citadels. You paste each doctrine once (EFT format, the same text you copy out of the in-game fitting window), pick its security band, and the page shows every structure as Compliant / Compliant + upgraded / Partial / Non-compliant / No doctrine, with a slot-by-slot diff and Copy / Appraise buttons for whatever's missing. Reads SeAT core only (corp structures + assets); no extra ESI scopes.

### ✅ New: Structure Compliance

- **Doctrine Compliance page** (new sidebar entry, view-tier): every Upwell structure your corp owns, compared against its doctrine. Worst-first ordering, collapsible per-structure cards, a green/amber/red verdict, and a three-column **current / required / diff** breakdown grouped by slot (high / med / low / rig / service), padded to the structure's real slot count so empty slots show too.
- **Doctrines keyed by (scope, type, security band).** One recommended fit per structure type per band: null / low / high / wormhole run different fits (WH detected by a J-coded system name). Scope is **per-corp or per-alliance** (a setting), and matching is forgiving: a doctrine applies to a structure scoped to its own corp OR its alliance.
- **Exact-or-upgrade matching.** A higher-tier same-family module (T2 where T1 is listed) or an extra rig still counts as compliant, badged **"Compliant + upgraded"**. Fighters / ammo are presence-of-any gates (the type is the pilot's choice); a fitted-but-offline service module optionally fails compliance (a setting).
- **Manage doctrines page** (admin-tier): paste the recommended fit in EFT, pick the band, set the fighter/ammo gates. Module names resolve against the SDE (published types win when a name is ambiguous, e.g. the two "Azbel" rows).
- **Copy / Appraise.** Copy the current fit, the recommended fit, or the missing-to-complete shopping list as an EVE multibuy list; when **Buyback Manager** is installed, "Appraise" sends the missing list straight to its appraisal page.
- **No data, never wrong.** A structure with no corp-asset data reads "No data" (not non-compliant); a structure with no matching doctrine reads "No doctrine" with a diagnosis of why (band vs scope mismatch).

### 🌐 Cross-plugin (Manager Core)

- **Capability** — `structure-manager:compliance.getForCorporation` exposes the full per-corp report over Manager Core's PluginBridge. HR Manager consumes it to render structure compliance inside Corp Health without owning the compute.
- **Event** — `structure.doctrine.changed` is published on the EventBus whenever a doctrine or compliance setting changes (payload: scope, structure type, band, action) so consumers can refresh. Registered in Manager Core's Topics registry.
- Both are **no-ops when Manager Core is absent** — the page works fully standalone.

### 🚀 Upgrade

One new table (`structure_manager_doctrines`) is created automatically on container restart. No data migration; no breaking changes.

Restart the front container to pick up the new page, routes, and capability registration.

ESI User-Agent bumps to `SeAT-StructureManager/2.0.3`.

---

## 🛠️ Version 2.0.2 — *May 2026*

Patch release on top of v2.0.1. Three independent bug-fix tracks that surfaced once v2.0.1 was running in production: a SeAT corp-assets refresh race causing false Metenox CRITICAL alerts and asymmetric "0 blocks" embed values, a metadata-encoding regression that started breaking the structure detail page once the related v2.0.2 write-side fix landed, and a Tier 1 fuel-event classification path that was over-flagging legitimate consumption as `withdrawal_bay` with wide forensics suspect-list fanout. Plus a Fuel Economics admin scope selector and a new diagnostic surface that makes the SeAT data-quality signal visible.

### 🐛 Bug Fixes

**SeAT corp-assets refresh race guards.** SeAT polls `corporation_assets` via a non-atomic DELETE-then-INSERT per corporation. SM's fuel-tracking code reads that table live every 10 minutes (notifications) and hourly (snapshots), and polls landing inside the refresh window were reading 0 for one fuel type while the other read correctly. For Metenox this caused false CRITICAL embeds saying "Fuel Blocks [LIMITING] 0 blocks (0h)" even when the structure had 100+ days of fuel left; for non-Metenox Upwell it caused the embed to read "0 blocks remaining" inside the same window. Six sites now apply a race-detection guard that skips the snapshot or notification when an asymmetric 0 or a 0-vs-`cs.fuel_expires` contradiction is detected: `NotifyUpwellLowFuel::getStructureFuelData` (Metenox and Upwell paths), `NotifyUpwellLowFuel::processCynoReagents` (Liquid Ozone + Strontium Clathrate), `FuelAlertController` Metenox page section, `TrackFuelConsumption::trackMetenoxFuel` snapshot writer, and `TrackFuelConsumption::trackStructureFuel` snapshot writer. Suspected races now land as warnings in `laravel.log` instead of false embeds in Discord.

**Metadata double-encoding on snapshot writes.** `TrackFuelConsumption::trackMetenoxFuel` and `trackStructureFuel` were passing `json_encode($metadata)` into the `structure_fuel_history.metadata` column while the model has the column cast to `array`. The cast then encoded the already-encoded string a second time, leaving the column with `"{...}"` (a JSON string wrapping a JSON object). Consequence: `JSON_EXTRACT` returned NULL in MariaDB, and Eloquent's `array` cast returned a string on read, eventually surfacing as a `TypeError: json_decode(): Argument #1 ($json) must be of type string, array given` on the structure detail page after the read sites' defensive paths were exhausted. Now passes the array straight through and lets Eloquent handle encoding. Forward-only cleanup migration `2026_05_01_000007` unwraps existing double-encoded rows in `structure_fuel_history` and `starbase_fuel_history` via `JSON_UNQUOTE`. Idempotent: re-runs are no-ops on already-clean rows.

**Defensive metadata decode at read sites.** Fixing the write side exposed a hidden bug at four read sites that did `json_decode($model->metadata, true)`. When the column actually returned an array (post-fix), those threw. Patched with the `is_array() ? as-is : decode()` pattern other sites in the codebase already used. Sites: `FuelConsumptionTracker::analyzeFuelConsumption` prev/curr pair and latestRecord decode, `TrackFuelConsumption::trackStructureFuel` previous-snapshot read, `SimulateFastConsumption::consumeFuel` POS metadata read.

**Tier 1 fuel-event classification false-positive fixes.** The fuel-theft detection path was over-flagging legitimate consumption as `withdrawal_bay`, with Tier 2 forensics fanning out wide suspect lists on top. A 2026-05-30 production audit on a single Azbel surfaced 25 false `withdrawal_bay` rows over 7 days, every one with `gap_minutes` 118-120 and `reserves_delta = 0`. Root cause was a `Carbon::diffInHours()` integer-floor: a 1h 59m gap reads as 1 whole hour, so `expected_consumption` is computed against half the actual elapsed time and the classifier sees a 2× over-burn. Three surgical fixes now stack on the `withdrawal_bay` promotion path:

  - **Minute-precision elapsed-time math.** Four sites that used `diffInHours($date, true)` for math (not for `>= N` integer threshold checks) now use `diffInMinutes($date, true) / 60.0`: `TrackFuelConsumption::trackStructureFuel` (both `$hoursElapsed` passed to the classifier and `$realHoursPassed` for consumption math), `TrackPosesFuel::handle`, `FuelConsumptionTracker::analyzeFuelConsumption`.
  - **Reserves-delta sanity check.** Before promoting to `withdrawal_bay`, the classifier now requires `reserves_delta < 0`. Real theft moves fuel somewhere; a quiet reserves column with a bay over-burn is service-spike-shaped, not theft-shaped. Downgrades to `consumption_anomaly`: still visible on the panel, no forensics dispatch.
  - **Minimum-magnitude gate.** New `FuelEventClassifier::THEFT_MAGNITUDE_HOURS = 12` constant. Promotes to `withdrawal_bay` only if `unexplained_delta >= expected_hourly × 12`. Real fuel theft moves meaningful quantities; the operational cost of moving fuel out and reselling it makes anything smaller not worth the risk. Auto-scales by the structure's own burn rate: Astrahus needs at least 144 unexplained blocks, Azbel at least 324, Keepstar at least 1440.

Walking the 7-day production audit through all three gates: zero false positives survive. Genuine thefts (large unexplained drop plus reserves drop) still classify as `withdrawal_bay` and dispatch forensics unchanged.

**Critical Alerts page Metenox layout.** When a Metenox's assets reads are mid-refresh (the same race that drove the wrong Discord embeds), the page now falls back to the existing "AWAITING FUEL DATA" placeholder and `cs.fuel_expires` time display instead of rendering misleading 0s and overriding `hours_remaining`. Pure UX guard, no data-side effect.

### ✨ Enhancements

**Fuel Economics admin corp-scope selector.** New header dropdown on the Fuel Economics page, gated to admins, toggles between "My Corporations" (the new default) and "All Corporations". Non-admin behaviour is unchanged: they remain scoped to their own corps, and the dropdown isn't rendered for them. The admin-visible default changes from the previous unscoped view to "My Corporations" — admins click the dropdown once per session to widen the view when they want it. Auto-submits on selection. The "Force refresh" link preserves the active scope in the URL.

**Snapshot poll coverage panel on Diagnostic → Data Integrity.** New group surfaces how many fuel-history snapshots each tracked structure (or active POS) has accumulated in the past 24h vs the expected hourly (Upwell) or 10-minute (POS) cadence. Surfaces a summary line plus the top 10 worst offenders. Pairs with the v2.0.2 race guards: gaps that come from the guards skipping a poll during SeAT's asset-refresh race are visible here so operators can tell rare healthy noise (1-3 misses/24h) from sustained upstream problems (12+/24h pointing at ESI scope or queue worker lag). Lazy-loads with the existing 300s Data Integrity cache pattern; no view changes needed.

### 🚀 Upgrade

One forward-only migration (`2026_05_01_000007_unwrap_double_encoded_fuel_history_metadata`) runs automatically on container restart, unwrapping any double-encoded `structure_fuel_history` and `starbase_fuel_history` rows from previous releases. Idempotent: safe to run repeatedly. Logs the affected row count.

Restart the front container to pick up the blade, controller, and service changes.

ESI User-Agent bumps to `SeAT-StructureManager/2.0.2` per CCP's third-party developer guidelines.

---

## 🛠️ Version 2.0.1 — *May 2026*

Patch release on top of v2.0.0 "The Ecosystem Era". UI/UX corrections caught while shaking down v2.0.0 in production, a small Help-page Version Status card ported from SeAT Broadcast, and a test-fixture upgrade that pairs with Mining Manager's upcoming v2.0.1 Metenox cargo readout.

### 🐛 Bug Fixes

**Critical Alerts — Metenox dual-fuel box layout**
The "Dual Fuel System Status" panel was rendering its header, fuel-blocks row, magmatic-gas row, and "Structure has no fuel" footer all on one horizontal line. The canonical `structure-manager.css` was applying `display: flex` to `.metenox-dual-fuel` for a compact widget elsewhere; the view-local CSS for Critical Alerts didn't override it, so canonical specificity won. The local rule now matches that specificity and explicitly sets `display: block`, restoring the intended stacked card layout.

**Diagnostic page — tab preservation across form POSTs**
Clicking any action button on a non-lazy diagnostic tab (Test Data, Notification Lab) used to bounce you back to Health Checks after the controller's `back()` redirect. Tab clicks now keep the URL in sync via `history.replaceState`, so form POSTs carry the `diag_tab` parameter in the Referer and land you back on the tab you were working in. Deep links to a specific tab also work cleanly now.

### ✨ Enhancements

**Version Status card on the Help page.**
New card sits right under the Plugin Info block on Help & Documentation. Shows the installed version (resolved via Composer's `installed.json`, falling back to `structure-manager.config.php` if Composer metadata is unavailable), the latest stable release from Packagist (cached 6 hours, fail-safe on Packagist outages), and an at-a-glance status badge: ✓ Up to date / ⚠ Update available / 🚀 Pre-release / 🌱 Development branch / — Unable to check. When an update is available a one-click "View release notes" link plus an upgrade-recipe block appear. Pattern ported verbatim from SeAT Broadcast where it was introduced first; the same shape will roll out to the other plugins.

### 📊 Documentation

**Notification Lab intro corrected.** Previous text claimed that leaving the Test webhook URL empty would route injected notifications to your real Discord channels with a `[TEST INJECTION]` banner. The code in `StructureEventHandler::dispatchTestNotification` does the safer thing: when the URL is empty, the webhook dispatch is skipped entirely (board upsert and EventBus publish still fire, but no Discord embed is sent). Intro now accurately describes both behaviours.

**Diagnostic Test Data tab — Metenox button description.** Updated to note the new `MoonMaterialBay` cargo seeding so operators know exactly what the button writes.

### 🧪 Test Fixtures

**`MoonMaterialBay` cargo seeded by the test-Metenox command.** `structure-manager:create-test-metenox` now writes a realistic mix of moon-ore stacks (Hydrocarbons, Atmospheric Gases, Evaporite Deposits, Silicates, Cobaltite, Euxenite) into the test Metenox's cargo bay so the Mining Manager v2.0.1 Metenox cargo readout renders end-to-end from a single artisan call. SM itself doesn't read `MoonMaterialBay` rows; this lives in SM because SM owns the test Metenox lifecycle. Default fill is ~90% so MM's "cargo full" alert fires on the fixture without further tweaking.

### 🚀 Upgrade

No migrations, no schema changes. Pure view, asset, controller, and service-version updates — restart the front container to pick up the blade + JS changes.

ESI User-Agent bumps to `SeAT-StructureManager/2.0.1` per CCP's third-party developer guidelines.

---

## 🎉 Version 2.0.0 — The Ecosystem Era — *May 2026*

Structure Manager v2.0.0 is the first public canonical release of the ecosystem-era plugin family. Where the original Structure Manager was a single-purpose fuel tracker, v2.0.0 sits at the centre of a connected plugin suite where Manager Core provides shared infrastructure, Mining Manager consumes Structure Manager's combat events for extraction-at-risk alerting, and SeAT Broadcast (`seat-discord-pings`) will consume the tactical-planning events for fleet calendar planning.

> **Mental model:** Structure Manager still works fully standalone. Every ecosystem feature is purely additive. Install Manager Core when you want faster detection and cross-plugin coordination; leave it out and Structure Manager keeps doing everything it used to, just at SeAT's native 15-20 minute notification cadence instead of ~2 minutes.

### 🚀 Headline Features

#### Plugin ecosystem integration
Structure Manager publishes a documented family of `structure.alert.*` events on Manager Core's EventBus:

| Event | Fires for | Tactical use |
|---|---|---|
| `structure.alert.shield_reinforced` | StructureLostShields, SkyhookLostShields | Defend at armor exit |
| `structure.alert.armor_reinforced` | StructureLostArmor | Final defense or evacuate |
| `structure.alert.destroyed` | StructureDestroyed, SkyhookDestroyed | After-action: clear timers, update intel |
| `structure.alert.anchoring_started` | StructureAnchoring, AllAnchoringMsg | Contest anchor before 24h completion |
| `structure.alert.sov_reinforced` | SovStructureReinforced | Fleet coverage for sov defense |
| `structure.alert.entosis_in_progress` | EntosisCaptureStarted, SovCommandNodeEventStarted | Counter-entosis NOW |
| `structure.alert.fuel_critical` | SM fuel poll (low fuel detected) | Schedule refuel run |
| `structure.alert.fuel_recovered` | SM fuel poll (refilled) | Clear calendar, cancel reminders |

Mining Manager already subscribes for extraction-at-risk alerts. SeAT Broadcast will subscribe (when its calendar build lands) for fleet-coverage calendaring with configurable pre-timer reminder pings.

#### Three-path ESI detection
Structure Manager now has three distinct paths for ESI notification detection, identifiable by the embed footer:

| Path | Footer label | Latency | When it runs |
|---|---|---|---|
| Manager Core fast-poll | `Fast Poll (Manager Core)` | ~2 minutes | MC installed + mode=auto |
| Manager Core sweep fallback | `SeAT Sweep (Manager Core)` | ~1 min after SeAT's 15-20 min bucket | MC installed + mode=auto (belt-and-braces) |
| Structure Manager native | `SeAT Native` | ~1 min after SeAT's 15-20 min bucket | MC absent OR mode=seat_native |

Detection mode is operator-configurable per install (Settings > Structure Events > ESI Detection Mode). Auto (default) uses MC fast-poll when available; `seat_native` opts out of MC fast-poll even when MC is installed; `off` disables detection entirely.

#### Attacker name resolution via public ESI
Discord embeds for combat events show real character / corporation / alliance names where possible (even for attackers who have never been a member of any corp on this SeAT install). A new `IdResolver` service uses a three-tier lookup chain:

1. SeAT's local info tables (`character_infos`, `corporation_infos`, `alliance_infos`) — instant
2. SeAT's `universe_names` secondary cache — instant
3. CCP's public ESI endpoint with 2-second timeout, results cached for 7 days

First-time attacker resolution adds ~250ms to alert dispatch; subsequent attacks by the same attacker resolve instantly from cache. Falls back gracefully to ID-only rendering on ESI outages.

#### Fuel Economics page (Manager Core required)
Dedicated page projecting structure fuel costs in ISK over weekly / monthly / quarterly / yearly windows. Per-system and per-structure breakdowns, daily-trend chart, cheapest-fuel-block suggestion with optimization-savings banner. Uses MC's pricing service; configurable market and price method per plugin in `Manager Core > Pricing Preferences`. Hidden from the sidebar when MC is not installed.

#### Operational security policy
Formal documentation of trust zones (SeAT auth + operator-controlled webhooks) and explicit rejection of feature classes that would leak tactical data outside those zones. ICS / iCalendar feed export, third-party data feeds, and similar will not ship: the reasoning is documented in-product (Help > Notifications > Operational Security) so the same conversation doesn't need to get relitigated for each request.

### 🛠 Operational Improvements

- **Corp scope defaults to "My Corporations"** — every list view (Upwell Structures, Control Towers, Fuel Reserves, Logistics Report, Critical Alerts) now defaults an admin to their *own* corporations instead of fire-hosing them with every corporation on the SeAT install. Each view carries a corporation-scope selector: "My Corporations" (default), individual corporations, and "All Corporations" (admin-only). Non-admins are unchanged — they were always, and still are, locked to their own corporations. Implemented as a `?scope=mine|all|<corpId>` request parameter resolved by a new `getScopedCorporations()` helper; the existing `getUserCorporations()` (actual access rights) is untouched, so the security boundary is unchanged — `scope=all` is honored only for admins.
- **Stale-structure hiding (Upwell only)** — when a corporation removes its ESI key, SeAT can no longer refresh that corp's structures: the row freezes, `fuel_expires` drifts months into the past, and the UI used to render a nonsensical "−142 days remaining" critical alert (which also inflated the critical count and the "total fuel needed" figure). Upwell structures whose `updated_at` is older than a configurable threshold are now hidden from the Upwell Structures list, Critical Alerts, and the Logistics Report. The threshold lives in **Settings > Stale Structure Visibility** (default 30 days; set to 0 to disable hiding). Resolved centrally by `FuelThresholds::staleStructureCutoff()`. **POS towers are exempt:** a `corporation_starbases` row only changes when the tower's state or settings change, so a stable or offline POS legitimately freezes its `updated_at` even while ESI polling is healthy; hiding on row age would drop healthy towers. POS activity is read from the tower state (online / offline / reinforced) instead.
- **Mode-change worker restart warning** — the ESI detection mode dropdown now has an explicit warning that flipping modes requires a worker restart (because the in-memory notification registry is per-process). A "Why isn't there a re-register button?" collapsible explains the per-process registry vs. DB-persistent pricing preference distinction. Settings save now flashes an explicit reminder when the mode actually changes.
- **Manager Core Plugin Bridge diagnostic improvements** — the MC admin dashboard shows worker-context registry snapshots (handlers registered, key pool size, plugins contributing) plus per-plugin integration badges (pricing types, EventBus subs, ESI handlers, recent publishes) and last-activity timestamps. Silent failures of cross-plugin integration become visible at a glance.
- **`cleanup-test-data` command** — symmetric teardown for everything the `create-test-*` and `inject-test-notification` commands create. `--dry-run` to preview, `--force` to skip confirmation. Bounded by `TestDataGenerator` safe ID ranges so real CCP data cannot be touched.
- **Better diagnostic page** — MC-aware detection-mode panel, registered handler status, per-source notification counts, pricing integration status.

### 📦 Architecture & Ecosystem

- **`structure.alert.*` event publishing** — the full 8-event family (shield_reinforced, armor_reinforced, destroyed, anchoring_started, sov_reinforced, entosis_in_progress, fuel_critical, fuel_recovered) registered in Manager Core's Topics registry with idempotency templates and required-field declarations.
- **Tactical-planning event payload contract** — every `structure.alert.*` event ships a uniform payload with `source_plugin`, `schema_version`, `event_id`, `event_type`, `category_group`, `severity`, `corporation_id`, `structure_id`, `structure_name`, `system_id`, `timer_ends_at`, attacker context (resolution_status, character/corporation/alliance fields), and a Structure Board deeplink. Subscribers calendar events with non-null `timer_ends_at`; null-timer events are "react NOW" alerts.
- **Unified timer extraction helper** (`computeTimerEndsAt`) handles all three CCP timer encodings (`corporation_structures.state_timer_end`, Microsoft FILETIME `decloakTime` for sov, CCP 100-ns ticks for `timeLeft` on anchoring). Subscribers see one uniform ISO 8601 field regardless of which CCP encoding the underlying notification used.
- **TypeIdRegistry consolidation** — POS tower metadata (42 towers with size/faction/modifier), POS_BASE_FUEL_RATES per size, SERVICE_FUEL_RATES for Upwell modules, FUEL_BLOCK_* constants, MAGMATIC_GAS, STRONTIUM, CHARTER_* (6 charters), UPWELL_TYPE_IDS (13 types). Hardcoded values for fields where SeAT's SDE has known errors (notably Tenebrex Cyno Jammer ID 37534 vs. SDE's 35839, faction-tower fuel modifiers).

### 📊 Documentation

- **In-app help completely rewritten for v2.0.0** — new "What's New in v2.0.0 — The Ecosystem Era" section as the marketing pitch with companion-plugin listing; ESI detection paths documented with testing recipes for each path; opsec policy section explicitly rejecting calendar export and external data feeds; tactical-planning event contract documenting payload schema + subscriber implementation guide; IdResolver subsection explaining the three-tier lookup chain.
- **All previously-undocumented commands now documented** — `process-notifications`, `track-structure-presence`, `publish-timer-schedule-events`, `prune-structure-board-timers`, `create-test-upwell-structures`, `inject-test-notification`, `cleanup-test-data`. Grouped into "Operational Background Jobs" (cron-driven) and "Test-Data Commands" (operator-invoked).
- **Plugin naming standardized to display names** in user-facing docs (`SeAT Broadcast` not "Pings", `Manager Core` not "MC"). Package strings appear in brackets on first prominent reference for install / debug context.

### ⚠️ Upgrade Notes

- **Backwards-compatible.** All migrations are forward-only and idempotent. No data loss, no manual reconfiguration required for existing installs.
- **Manager Core is optional but recommended.** Without it, Structure Manager works exactly as it did before (15-20 min detection cadence via SeAT's native notification bucket). With it, you get ~2-minute detection plus the cross-plugin integrations.
- **Changing the ESI detection mode requires a worker restart** to apply uniformly. The settings page now flashes an explicit reminder when the mode changes. The in-memory notification registry is per-process; only a fresh boot can re-evaluate which registrations apply.
- **Worker container must have the same plugin code as front.** Run `composer update` (or your container's equivalent) on every container that boots Laravel: `front`, `worker`, `scheduler`. Otherwise the worker may have stale code that doesn't match the front-end UI.

### 🐳 Upgrading via SeAT Docker

```bash
# 1. Edit your seat-docker .env file. Add mattfalahe/manager-core to the
#    SEAT_PLUGINS list (or whatever your template names the plugin list
#    env var) IF you want the ecosystem features. Skip this step if you
#    want to stay standalone.
nano .env

# 2. Stop the stack (pass all three compose files)
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml down

# 3. Bring it back up. The entrypoint composer-installs the new plugin
#    list, runs all pending migrations, and SeAT comes up ready.
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d

# 4. Watch the front container boot (optional but reassuring)
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml logs -f front
```

### 🚀 Additional v2.0.0 features

These features landed during the dev-4.0 development cycle and ship together as part of v2.0.0. The "Headline Features" section above covers the core architecture; this section adds the broader feature set built on that foundation.

#### Pre-Timer Reminder Pings (T-24h / T-6h / T-1h)

Scheduled Discord reminders fired 24 hours, 6 hours, and 1 hour before a structure timer expires. Lets fleet leadership plan doctrine + roster on a predictable rhythm — *tomorrow plan / tonight prepare / hour-out ping* — rather than scrambling when the under-attack alert fires.

Six dedicated notification categories (`events.pre_timer_armor`, `_hull`, `_sov`, `_nodes`, `_hostile`, `_defense`) — operator routes each event type independently via the Notifications panel. Combat reminders enabled by default; manual-op reminders opt-in.

**Manager Core required** for the EventBus subscription that drives reminders. Without MC, under-attack alerts still fire via SeAT native — only the scheduled reminders are gated by MC.

#### Attacker Threat Intel (zKillboard enrichment) — opt-in

Optional follow-up Discord embed posted ~1-2 seconds after each under-attack alert with the attacker's zKillboard profile: kill count, top-flown ship, danger ratio, gang ratio, and a synthesized threat tier ("Professional", "Active", "Casual", "Dormant", "Cold"). FCs decide fleet form-up based on threat assessment.

**Async** — never delays the primary alert. **Opt-in by design** — disabled by default because it makes external HTTP calls to zKillboard. Enable via Settings > Structure Events + bind the `events.attacker_threat_intel` category. **Standalone** (no MC required). 7-day cache; only public attacker character IDs leave SeAT (opsec-safe).

#### Under-attack board behavior + escalation cleanup

`StructureUnderAttack` notifications create a board row with an "UNDER ATTACK" badge and 15-minute auto-dismiss window (matching CCP's auto-repair behavior for transient attacks). If the attack escalates to `StructureLostShields`, the under_attack row is proactively dismissed in favor of the proper `reinforce_armor` row with the real `state_timer_end`. No more ghost rows lingering after a transient attack.

Same fast-dismiss pattern applies to `EntosisCaptureStarted` rows — 60-min synthetic deadline (covers ~2 entosis cycles) instead of the 4-hour grace, so stale "ENTOSIS ACTIVE" rows clear from the board promptly.

#### FINAL TIMER awareness

Structures with no separate hull reinforce timer — **medium Upwell** (Astrahus / Raitaru / Athanor), **FLEX navigation** (Ansiblex / Pharolux / Tenebrex), and **Equinox single-cycle** structures (Metenox / Orbital Skyhook) — now show a red `⚠ FINAL TIMER` indicator on the Structure Board, in under-attack Discord embeds, and in pre-timer reminders. Makes the "this is the last fight" stakes visible at a glance.

EventBus `structure.alert.armor_reinforced` payload includes `is_final_timer: bool` so cross-plugin subscribers (Mining Manager extraction_at_risk, future Pings calendar) can prioritize accordingly. Backward-compatible — old subscribers ignore unknown fields.

#### Notification routing policy: explicit opt-in

The notification category schema ships with **18 categories** across three namespaces (`upwell.*` / `events.*` / `pos.*`). Each has its own master toggle, default role mention, and webhook bindings via the Notifications panel.

**Default state on fresh install:** all categories created with sensible enabled/disabled defaults, but **no webhooks are auto-bound**. Operators bind webhooks explicitly per category via the UI. Prevents surprise routing where existing webhooks would otherwise inherit every category's traffic post-upgrade.

#### Discord role picker

Inline slide-down role picker on every role-mention input across SM. Detects installed Discord-role provider packages (`mattfalahe/seat-discord-pings`, `warlof/seat-discord-connector`, etc.) and presents a deduplicated, color-coded role list. Operators no longer need to copy raw Discord snowflake IDs.

#### Notification Routing Map

A read-only **Routing Map** tab in Settings shows, at a glance, where every notification category delivers and which Discord role it pings, computed from the live configuration. Grouped per namespace (Upwell / Structure Events / POS), it lists each category, its bound webhooks, the corporation scope, and the resolved role mention, tagged with the precedence tier that won (`L1` binding override / `L2` category default / `L3` webhook legacy). Categories that are enabled but bound to no webhook are flagged as "firing nowhere"; `pre_timer_*` categories show a "needs Manager Core" reason when MC is absent (their reminders ride MC's EventBus).

Role-mention inputs across the Notifications panel now also **translate raw Discord role IDs into readable names**: a `<@&1234...>` value resolves to `@Fleet Commander` (with the role's colour) when the ID is known to an installed Discord role source, and is flagged when it is not. The precedence ladder is labelled **L1 / L2 / L3** consistently across the legend, the role inputs, and the Routing Map.

#### Fuel Forensics — event reclassification (Tier 1)

The v1.x fuel tracker treated every negative bay delta as "refuel" and every positive bay delta as "consumption". A 5,000-block theft looked identical to a 4,032-block legit refuel. v2.0.0 reclassifies every fuel-tracking poll into one of **eight distinct event types**:

| Event type | Detection rule |
|---|---|
| `consumption_normal` | Bay went DOWN ≤ expected consumption × 1.15 (within ±15% of expected) |
| `consumption_anomaly` | Bay went DOWN 15-50% more than expected (likely service activation) |
| `refuel_internal` | Bay went UP AND reserves went DOWN by ≥80% of bay gain → moved from CorpSAG |
| `refuel_external` | Bay went UP AND reserves did NOT change → fuel added from outside |
| `withdrawal_bay` | Bay went DOWN by ≥1.5× expected consumption |
| `withdrawal_reserves` | CorpSAG dropped ≥500 without matching bay gain → fuel left the corp |
| `unexplained_gain` | Bay went up with no matching reserve drop |
| `unclassified` | First snapshot or no baseline yet |

**Recent Fuel Records** in the structure detail page now renders color-coded badges per row (green refuel, red withdrawal, gray consumption, yellow anomaly). Each badge has a tooltip explaining the classification.

Hard ESI limit (documented in-product): ESI does not expose actor identity for asset moves. Classification is based on quantity deltas, not who-did-it.

#### Fuel Forensics — suspect narrowing (Tier 2)

For each `withdrawal_*` event, an async `WithdrawalForensicsJob` builds a per-event candidate list of corp members who **collaterally match** four signals:

| Signal | Source | Weight |
|---|---|---|
| Online during ±1h window | `corporation_member_trackings` | +30 |
| Personal asset gain match | `character_assets` | +40 |
| Has any corp title | `corporation_member_titles` | +20 |
| Sold matching fuel ≤48h after event | `character_wallet_transactions` | +30 |

Scores bucket into **HIGH / MEDIUM / LOW** confidence (≥60 / 30-59 / 10-29). Rows below 10 are dropped as noise.

Withdrawal rows on the structure detail page gain an expandable forensics panel listing candidates with confidence badges, score bars, signal pills, and zKB profile links. The panel header explicitly states: *"ESI does not expose who moved this fuel — these candidates are inferred from collateral SeAT data."* False positives are inevitable (logistics alts look like thieves). The system catches lazy thieves; careful market-alt thieves escape.

Tiers 3-5 (per-structure Z-score baselines, ISK valuation via MC, stewardship leaderboard) deferred — see internal roadmap.

#### External Reserves Tracking (NPC stations + foreign Upwells)

v1.x only saw CorpSAG fuel inside corp-owned Upwell structures. A corp staging refuel hauls in Jita 4-4 (NPC station Office rental) or in a friendly alliance-mate's Fortizar (foreign Upwell with Office rental) had those reserves completely invisible to the plugin. v2.0.0 sweeps `corporation_assets` corp-wide and resolves CorpSAG fuel inside Office containers regardless of whether the container sits in an NPC station or a foreign Upwell — using `staStations` + `mapDenormalize` for NPC stations and `universe_structures` + `mapDenormalize` for foreign Upwells.

**Fuel Reserves** page now groups by solar system and shows external holdings as "External" badged cards alongside owned Upwells. Each external location resolves to its real EVE name (e.g. *"Jita IV - Moon 4 - Caldari Navy Assembly Plant"* for NPC, or *"3AE-CP - Cosmos Collective Cat Cafe"* for foreign Upwells) and its actual solar system.

**Scope:** NPC stations + foreign Upwells. The only verdict skipped is `unknown_location` (resolution failure — location_id doesn't match any structure or station), since rendering "Unknown Location" cards is UI noise with no actionable info.

**Depletion reconciliation:** every `track-fuel` poll runs a corp-wide reconciliation pass after both sweeps complete. For every `(structure_id, fuel_type, location_flag)` tuple with a positive latest quantity, it verifies the fuel is still physically present in `corporation_assets` (checking both direct placement and nested-Office traversal). Tuples that no longer match insert a depletion row (`reserve_quantity=0, quantity_change=-previous, is_refuel_event=true`) to close out the audit trail. Without this, the latest snapshot of a CorpSAG that had fuel moved out would stay at the old positive quantity forever — and a move to a new location would render as double-counted fuel in two places. Depletion rows appear correctly on the Fuel Withdrawals tab as proper withdrawal events with negative `quantity_change`; UI layers filter `reserve_quantity > 0` so the system view doesn't show "0 blocks" cards.

**Phantom withdrawal safety net** — the original Fuel Withdrawals page would show endless hourly `−57,000` rows from a CorpSAG that hadn't actually moved any fuel. The smoking-gun diagnostic from an affected install showed eleven separate physical stacks of Hydrogen Fuel Block (`58,000 + 10 × 1,000`) sitting in a single CorpSAG3 inside an Office container. The root cause turned out to be a dedup mismatch in `trackStructureReserves` + `trackExternalReserves`:

> EVE does NOT auto-merge identical items moved into CorpSAG hangars by different characters or at different times. A corp can easily end up with N separate physical stacks of e.g. Hydrogen in the same CorpSAG. Pre-v2.0.0 the tracker iterated each physical stack separately and compared each one to a per-tuple `lastReserve`. Result: every poll the dedup memory bounced between the 58k stack and the 1k stacks, writing a mirror pair of rows (`+57,000` / `−57,000`) into `structure_fuel_reserves` every cycle even though no fuel had actually moved.

Fixed in four layers:

- **Write-side aggregation** — both `trackStructureReserves` and `trackExternalReserves` now group the raw `corporation_assets` rows by `(fuel_type_id, location_flag)` (or `(actual_location_id, fuel_type_id, location_flag)` for external) and SUM the stack quantities into a single logical reserve before the `lastReserve` comparison. One row per tuple per poll, regardless of how many physical stacks the corp has lying around. Stack item_ids are preserved in `metadata.stack_item_ids` for audit.
- **Depletion-reconciliation debounce** — `reconcileDepletedReserves` requires absence across **two consecutive polls** before committing a depletion row. Streak counter lives in Redis (`sm:depletion_absence:<corp>:<structure>:<fuel>:<flag>`, TTL 6h), cleared on detection. Defends against SeAT's `corporation-assets` refresh being non-atomic (DELETE-then-INSERT, no transaction) — a poll that lands inside the refresh window now can't write a phantom by itself.
- **Display-side filter** — `FuelReserveController::detectPhantomPairs` hides two phantom signatures from the UI: (A) any `is_refuel_event` row that has a mirror `+N` companion in the same tuple within 5 minutes (the dual-stack signature); (B) any `depletion_reconciliation` row that is followed within 4 hours by a return-to-positive row (the reconciliation-race signature). Historical phantom rows from before the write-side fix shipped will simply stop appearing in the UI; they remain in the DB for audit until the operator runs the cleanup command.
- **Cleanup command** — `php artisan structure-manager:cleanup-phantom-withdrawals` does two SQL self-joins to detect two distinct phantom signatures: **(A) symmetric mirror pairs** (`+N` and `−N` rows in the same tuple within `--window-seconds=300`, both halves deleted), and **(B) first-poll phantoms** (a `−N` row whose mirror is the very first observation of the tuple, with `quantity_change=NULL` — paired by the mathematical fingerprint `A.previous_quantity = B.reserve_quantity`, only the phantom side deleted, the first-observation audit row kept). Default is dry-run; pass `--force` to actually delete. Optional `--corp=ID` scopes to a single corporation for multi-corp installs. Explicitly excludes `depletion_reconciliation` rows from both pair-detection self-joins (uses LIKE on the raw metadata string to survive the legacy double-encoded JSON) so legitimate move-out audit rows are never wiped just because someone happened to refuel within the window.

- **Automatic cleanup on upgrade** — migration `2026_05_01_000006_cleanup_phantom_dual_stack_pairs` runs the same SQL logic unconditionally during the v1.x → v2.0.0 upgrade. SeAT Docker auto-applies migrations on container restart, so operators don't need to manually invoke the artisan command — the Fuel Withdrawals UI is clean on first load after upgrade. Scoped to the last 365 days; capped at 100,000 rows per signature for migration speed (operators with pathological backlogs get a log warning telling them to re-run the manual command). Idempotent — re-running on a clean install is a no-op. Forward-only.

**Metadata double-JSON-encoding fix** — the `StructureFuelReserves` model has `protected $casts = ['metadata' => 'array']`, which means Laravel handles JSON-encoding on save and decoding on read. Three call sites in `TrackFuelConsumption` (`trackStructureReserves`, `trackExternalReserves`, `reconcileDepletedReserves`) were passing `json_encode([...])` to the `metadata` column, which Laravel then encoded AGAIN. The column ended up holding a JSON string that wrapped a JSON object (`"{\"tracking_method\":\"nested_office\",...}"`), which made `JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.tracking_method'))` return NULL in MariaDB and silently broke downstream queries — cleanup, diagnostic forensic candidate lookup, and audit reports. Now passes the array directly so the cast can do its job.

#### Fuel Withdrawals — pagination + division names

The Fuel Withdrawals table on the Reserves page was unpaginated, returning the full 30-day event list as a single JSON blob. For active alliance installs with hourly refuel cadence this could be thousands of rows. Now:

- **Server-side pagination** with operator-selectable page size (25 / 50 / 100 / 200 per page).
- **First / Prev / Next / Last** controls + row-count info ("Showing 1-50 of 1,247 withdrawals").
- **"From Location" column renamed to "From Hangar"** and shows both the `CORPSAG3` flag AND the in-game custom hangar name (resolved from `corporation_divisions`).
- **"Quantity Withdrawn" renamed to "Quantity Change"** and now shows the signed delta (green `+N` for refuels, red `−N` for withdrawals) plus a `before → after` sub-line. A row that reads `−57,000` with `58,000 → 1,000` underneath makes it instantly obvious whether a large number is a real movement or a phantom snapshot. A `Reconciled` badge marks synthetic rows written by the corp-wide depletion reconciliation pass (fuel moved out, last positive snapshot closed to zero) so operators can distinguish them from primary ESI-detected withdrawals.
- Auto-refresh preserves the operator's current page.

#### Settings UI — hangar names in Reserves Tracking

The Reserves Tracking section of Settings listed hangars as plain `Division 1..7`. Operators had to remember which division corresponded to which in-game hangar tab. Each checkbox now shows three stacked lines:

```
☑  Division 1
   FUEL HANGAR              ← in-game name (resolved from corporation_divisions)
   CorpSAG1                  ← ESI location_flag (monospace)
```

When the operator straddles multiple corps with different names for the same division, all distinct names render joined with " / ".

#### Webhook Delivery Telemetry

The #1 ops question — *"did my Discord webhook actually fire?"* — is now visible at a glance on the Health Checks diagnostic tab without grepping `laravel.log`. v1.x dispatched via raw `Http::post()` and threw the result on the floor; v2.0.0 routes every dispatch through `WebhookDeliveryService` which writes a telemetry row to `structure_manager_webhook_deliveries` capturing:

- HTTP status code (0 = connection failure / timeout)
- Success flag
- Round-trip duration in ms
- Notification category that triggered the dispatch
- Payload summary (e.g. *"structure_under_attack: 3AE-CP Fortizar"*)
- Error message on failure (truncated to 500 chars)

**Diagnostic surface** — new *"Webhook Delivery Health (Last 24h)"* section on the Health Checks tab. Per-webhook table showing status badge, attempts count (with ok/fail breakdown), 24h success rate (color-coded ≥95% green / ≥50% yellow / <50% red), average response time, last attempt time, last failure with HTTP code + error preview.

**Retention** — 30 days, pruned by the existing daily `structure-manager:cleanup-history` 3 AM tick. Active alliance installs producing thousands of dispatches per day stay bounded at <100k rows.

**Refactored 5 dispatchers** to use the centralized service: `NotifyPosLowFuel`, `NotifyUpwellLowFuel`, `StructureEventHandler`, `PreTimerReminderHandler`, `DispatchAttackerThreatIntel`.

#### Diagnostic Page Overhaul

Comprehensive improvements to the `/diagnostic` admin page (10 tabs, admin-only, intentionally not in sidebar):

- **Default landing tab is always Health Checks.** Pre-fix the JS restored the last-clicked tab from localStorage — operators who clicked into Test Data once kept landing there. Now every fresh visit opens on Health Checks; URL deep-links (`?diag_tab=X`) still win.
- **Lazy-load for heavy tabs** — System Validation, Settings Health, and Data Integrity now follow the same pattern Fuel Trace has used since launch. Tab data only computes when its tab is active. Cold-load is much faster (Health Checks only); heavy tabs pay on first click then cache for repeat visits. Cache TTLs: 1800s / 300s / 30s respectively.
- **Per-tab intro boxes** — every tab opens with a uniform "What this tab does / When to use / Heads up" intro. Diagnostic page is intentionally NOT in Help & Documentation, so tab intros are the only place operators learn each surface's purpose.
- **Hidden deprecated-at-default settings** — Settings Health audits deprecated keys (e.g. `pos_webhook_url`, `pos_webhook_enabled`) but suppresses them from the rendered list when at default. They'd only show if an operator accidentally set a value, with a loud WARN. A small footer lists what's been hidden.
- **N+1 fix + 60s caching** on the heavy `check*` methods (ESI coverage, notification state, polling state, pricing integration, webhook delivery). Eliminated synchronous SDE lookups in the test-lab loop.
- **Notification Lab gains the danger-zone warning banner** that Test Data has — Lab is arguably MORE dangerous because forgetting to set the Test webhook URL sends fake injections to real Discord channels.
- **Fuel Trace v2 surfaces** — two new steps for Upwell structures: event classification breakdown (last 30 polls) and forensic candidates list (for the latest withdrawal event).
- **Sample Alert form moved** from Notification Testing → Notification Lab. Testing now contains only real-job triggers; Lab contains all synthetic-data dispatch paths.

### 📦 Migration

All v2 schema changes ship as **six forward-only migrations** with the `2026_05_01_*` date prefix:

- `2026_05_01_000001_create_structure_manager_v2_core_schema` — all v2 table CREATE statements, drops the dormant `structure_manager_esi_key_holders` table (Manager Core owns the key pool now)
- `2026_05_01_000002_seed_structure_manager_v2_notification_categories` — seeds all 18 categories with sensible defaults
- `2026_05_01_000003_run_structure_manager_v2_forward_cleanups` — forward-only data cleanups (legacy POS strontium board rows, stale mislabeled under_attack rows from pre-v2 mapping)
- `2026_05_01_000004_extend_structure_fuel_schema_for_v2` — Part A: adds `event_type`, `expected_consumption`, `unexplained_delta`, `reserves_delta` columns to `structure_fuel_history` + creates `structure_fuel_event_candidates` table for Tier 2 forensics. Part B: adds `location_type`, `location_name`, `location_system_id`, `location_system_name` columns to `structure_fuel_reserves` (backfills existing rows as `owned_structure`)
- `2026_05_01_000005_create_webhook_delivery_telemetry_table` — creates `structure_manager_webhook_deliveries` for per-dispatch telemetry (status code, duration, success, category, error message)
- `2026_05_01_000006_cleanup_phantom_dual_stack_pairs` — forward-only cleanup of phantom mirror-pair + first-poll-phantom rows in `structure_fuel_reserves` from the pre-v2.0.0 dual-stack-not-aggregated bug. Runs automatically during the upgrade. Capped at 100k rows per signature for migration speed

Forward-only, additive, defensively guarded with `Schema::hasTable` / `Schema::hasColumn` checks. Upgrades from v1.x preserve all settings, webhooks, fuel history, POS data, and structure presence tracking. The legacy `esi_attack_role_mention` setting is auto-migrated to the new `events.structure_attack` category role_mention on first run.

### 🤝 Companion Plugins

- **Manager Core** (`mattfalahe/manager-core`) — the optional hub. Adds 10-15x faster ESI detection via the shared key holder pool, MC pricing service for the Fuel Economics page, EventBus for cross-plugin events, SDE service, REST API, comprehensive diagnostic dashboard.
- **Mining Manager** (`mattfalahe/mining-manager`) — already integrated. Subscribes to `structure.alert.*` events for extraction-at-risk alerts on reinforced moon-mining refineries. Uses MC's pricing service and the shared director key pool.
- **SeAT Broadcast** (`mattfalahe/seat-discord-pings`) — already integrated with Manager Core's EventBus. A planned calendar build will consume Structure Manager's tactical-planning events to render a fleet-coverage calendar with configurable pre-timer reminder pings (24h / 2h / 30min before reinforce / anchoring timers).
- **Corp Wallet Manager** (`mattfalahe/corp-wallet-manager`) — integrated with Manager Core for cross-plugin wallet events.
- **HR Manager** (`mattfalahe/hr-manager`) — integrated with Manager Core for cross-plugin member-lifecycle events.

### Limitations & honest disclosure

- **Calendar / ICS export will not ship.** Timer data is tactical intelligence in EVE; exporting it to third-party calendar services (Google, Apple, Outlook) is an opsec failure mode. The reasoning is documented in-product. The in-app Structure Board + the existing Discord webhook channels are the operator-controlled trust zones for timer info.
- **Fast-poll detection requires director characters** in Manager Core's shared ESI key pool. Without enrolled directors, MC's poll exits cleanly each minute with nothing to do; SM's native sweep fills in.
- **First-time attacker resolution adds ~250ms** to alert dispatch when the attacker isn't in any local cache. Acceptable for a critical security ping. Subsequent attacks by the same pilot resolve instantly. Worst case (CCP's public ESI is down): the embed renders the ID-only "Pilot ID #N (name not cached)" form exactly as before.

---

## Version 1.0.11 — *November 2025*

### 🐛 Bug Fixes

**Fixed notifications for unanchored/removed POSes**

**Issue:** Users received critical fuel notifications for POSes that had already been unanchored or removed from the game. The POS was not visible in the plugin UI or SeAT, but notifications continued with stale data showing "Last updated 1h ago", "11h ago", etc.

**Root Cause:** The notification job queried historical records (`starbase_fuel_history`) without verifying if the POS still existed in the current corporation holdings (`corporation_starbases`). When a POS was unanchored, it was removed from ESI data but old history records with state=4 (online) remained, triggering repeated notifications.

**What's Fixed:**

- **Added POS existence verification** - Notification job now validates POSes exist in `corporation_starbases` before sending alerts
- **Primary query filter** - Added `whereExists` clause to exclude POSes no longer in corporation holdings
- **Secondary safety check** - Per-POS existence verification catches race conditions
- **Orphaned POS cleanup** - Tracking job now detects and marks removed POSes as unanchored (state=0)
- **Notification state reset** - Orphaned POSes have all notification tracking fields cleared

**Technical Changes:**
- `NotifyPosLowFuel.php`: Added DB facade import and existence checks
- `TrackPosesFuel.php`: Added `cleanupOrphanedPoses()` method that runs after each tracking cycle

---

## Version 1.0.10 — *November 2025*

### Added
- Multiple webhook support with per-webhook configuration (corporation filters, location filters, role mentions)
- Zero strontium behavior handling for POSes (proper critical alerts and status detection)
- Status-based POS notifications (good → warning → critical transitions with optional reminders)
- Final 1-hour alert for POSes before going offline
- `simulate-consumption` command for rapid fuel consumption testing
- Webhook test button in settings for connectivity verification
- Enhanced reserve tracking with nested Office container support

### Changed
- Renamed "Recent Refuel Events" section to "Fuel Withdrawals" for clarity
- Fuel Withdrawals now only shows Upwell structures (excludes POS and Metenox)
- Enhanced refuel event detection logic
- Updated help documentation with corrected command schedules
- `track-fuel` command now documented as handling both fuel bays and reserves
- `analyze-consumption` command now includes `--structure` and `--corporation` options

### Fixed
- POS and Metenox entries incorrectly appearing in Fuel Withdrawals section
- Incorrect command schedules in help documentation (analyze-consumption)
- Duplicate "Track Fuel Reserves" section in help documentation
- Zero strontium alert triggers not working correctly

### Documented
- Added missing `cleanup-history` command documentation
- Added missing `simulate-consumption` command documentation
- Removed confusing duplicate command sections
- Added command options and usage examples throughout
- Corrected all command schedules (hourly at :15/:30, every 10 minutes, etc.)

---

## Version 1.0.9 — *November 2025*

### 🐛 Bug Fixes

**Fixed POS State Recognition and Critical Alerts Filtering**

**Issue:** POSes were not appearing correctly in critical alerts and notifications regardless of their state.

**What's Fixed:**

- **Fixed POS state recognition** - Plugin now correctly identifies POS states (unanchored, offline, onlining, reinforced, online, unanchoring)

- **Critical alerts page filtering** - Critical alerts page will now only show POSes that are **online** or **reinforced** and actively consuming fuel. POSes in other states (offline, unanchored, etc.) are excluded from alerts as they do not consume fuel.

- **Notification filtering** - Discord/Slack notifications will now only be sent for POSes in **online** or **reinforced** states. Any other state will be ignored.

- **Added POS state badge** - Control tower list now displays a badge showing the current state of each POS for better visibility.

- **Added state validation checks** - Enhanced validation to ensure state recognition is accurate throughout the plugin.

**State Behavior:**
- **Online (state 4)** - POS is operational and consuming fuel → Alerts enabled
- **Reinforced (state 3)** - POS is in reinforced mode and consuming fuel → Alerts enabled
- **Offline (state 1)** - POS is anchored but offline → Alerts disabled (no fuel consumption)
- **Unanchored (state 0)** - POS is not deployed → Alerts disabled
- **Onlining (state 2)** - POS is coming online → Alerts disabled
- **Unanchoring (state 5)** - POS is being unanchored → Alerts disabled

---

## Version 1.0.8 — *November 2025*

### 🎉 Major Features

#### Legacy Player Owned Starbases (POS) Support
Complete fuel management system for legacy Player Owned Starbases (Control Towers), bringing the same comprehensive tracking capabilities to POS towers that Upwell structures already enjoy.

**Multi-Resource Tracking**
- **Fuel Blocks**: Full consumption tracking based on tower size (Small: 10/hr, Medium: 20/hr, Large: 40/hr)
- **Strontium Clathrates**: Defensive resource monitoring with reinforcement timer calculations
- **Starbase Charters**: Automatic detection and tracking for high-security space (1/hour consumption)
- **Faction & Officer Towers**: Full support for fuel efficiency bonuses

**Smart Security Space Detection**
- Automatically detects system security level (High-Sec, Low-Sec, Null-Sec, Wormhole)
- Enables charter tracking only in high-security space
- Handles both sovereign and NPC null-sec correctly
- No manual configuration required

**Limiting Factor Detection**
- Identifies which resource (fuel, strontium, or charters) will run out first
- Visual `[LIMITING FACTOR]` badges highlight priority resources
- Helps optimize hauling operations and prioritize refueling efforts
- Separate status tracking for each resource type

**Real-Time Monitoring**
- POS fuel tracking every 10 minutes (vs 1 hour for Upwell structures)
- Daily consumption analysis at 01:00 AM
- 90-day historical data retention
- Automatic refuel event detection

**Comprehensive Dashboard**
- Dedicated "Control Towers" page with filterable table
- Color-coded status indicators (Critical/Warning/Normal/Good)
- Multiple resource display (fuel, strontium, charters) in single view
- Days/hours remaining calculations for each resource
- Corporation filtering for multi-corp management
- System security status display

**Detailed POS Pages**
- Individual detail pages for each POS with full analytics
- Separate resource cards for fuel blocks, strontium, and charters
- Historical consumption graphs (90 days)
- Refuel event timeline
- Reserve status from corporation hangars
- Fuel projections (7, 14, 30, 60, 90 days)
- Critical alerts with actionable information

#### Discord & Slack Webhook Notifications
Advanced notification system for POS fuel alerts with intelligent status-based alerting and customizable intervals.

**Rich Webhook Integration**
- Discord and Slack webhook support
- Color-coded embeds (Red: Critical, Yellow: Warning)
- Detailed resource information in structured format
- System location, security status, and corporation details
- Limiting factor emphasis in notifications
- Customizable webhook avatar (uses your webhook configuration)

**Smart Notification System**
- **Status-Based Alerts**: Notifications sent on status transitions (Good → Warning → Critical)
- **Critical Stage Reminders**: Optional interval reminders during critical stage
  - Fuel/Charters: Default 6 hours (configurable 1-24 hours, or disable with 0)
  - Strontium: Default 2 hours (configurable 1-12 hours, or disable with 0)
- **Final Alert**: Urgent notification sent exactly 1 hour before POS goes offline
- **Independent Tracking**: Fuel and strontium alerts tracked separately per POS
- **Spam Prevention**: Status flags reset automatically when POS returns to good status

**Configurable Thresholds**
- **Fuel Blocks**: Critical < 7 days, Warning < 14 days (customizable)
- **Strontium Clathrates**: Critical < 6 hours, Warning < 12 hours, Good < 24 hours (customizable)
- **Starbase Charters**: Critical < 7 days, Warning < 14 days (customizable)
- Validation ensures critical thresholds are always less than warning thresholds

**Discord Role Mentions**
- Optional role mentions for critical alerts (@role support)
- Easy role ID configuration with helper instructions
- Developer mode integration guide in documentation

**Notification Testing**
- Built-in webhook test button in Settings
- Immediate feedback on webhook connectivity
- Test message with sample embed format

#### Settings Page
Brand new Settings page providing centralized configuration for all plugin features.

**Notification Settings Tab**
- Enable/disable POS webhook notifications
- Webhook URL configuration (Discord/Slack)
- Discord role mention field
- Critical stage reminder intervals (fuel and strontium)
- Test webhook button for connectivity verification

**Threshold Settings Tab**
- Customizable alert thresholds for all resource types
- Fuel blocks: Critical and Warning day thresholds
- Strontium: Critical, Warning, and Good hour thresholds
- Starbase charters: Critical day threshold
- Real-time validation of threshold relationships

**Reserves Tracking Settings Tab**
- Corporate hangar exclusion selector (Hangars 1-7)
- Visual checkbox interface (Checked = Tracked, Unchecked = Excluded)
- Applies to both Upwell structures AND POSes
- Useful for excluding hangars used for:
  - Market trading operations
  - Logistics staging areas
  - Personal storage
  - Contract fulfillment

**Settings Management**
- Default values restoration button
- Form validation with helpful error messages
- Cache clearing on settings updates
- Persistent configuration across sessions

#### Help & Documentation Page
Comprehensive, searchable documentation system replacing the old About page.

**Complete Coverage**
- 9 major documentation sections with navigation sidebar
- Plugin overview and key features
- Getting started guide with installation steps
- Detailed feature explanations:
  - Fuel mechanics for Upwell structures
  - Metenox Moon Drill dual-fuel system
  - POS management and resource types
  - Notification system setup
  - Settings configuration
  - Pages guide (all plugin pages explained)
- Artisan commands reference with examples
- 15 FAQ entries covering common questions
- 6 troubleshooting issues with solutions

**Interactive Features**
- Live search functionality across all documentation
- Smooth navigation with URL hash support
- Collapsible FAQ accordion
- Direct links to plugin pages
- GitHub repository integration
- Plugin information sidebar with version, license, changelog links

**User-Friendly Design**
- Clean, modern interface with icons
- Color-coded sections for easy scanning
- Code examples with syntax highlighting
- Step-by-step instructions
- Visual indicators and badges explained
- Pro tips and best practices

**Comprehensive Troubleshooting**
- Issue 1: Structures Not Appearing
- Issue 2: Incorrect Fuel Consumption Numbers
- Issue 3: Missing Reserve Data
- Issue 4: Metenox Dual-Fuel Not Showing
- Issue 5: Charts Not Loading on Detail Page
- Issue 6: POS Notifications Not Working (NEW)

### ✨ Improvements

#### Navigation & Organization
- **Renamed Page**: "Fuel Status" → "Upwell Structures" for clarity
- **New Navigation Tab**: "Control Towers" for POS management
- **New Navigation Tab**: "Settings" for centralized configuration
- **Improved Menu Structure**: Logical grouping of structure types
- **Page Descriptions**: Clear labels distinguish Upwell vs POS structures

#### Reserve Tracking Enhancements
- **Hangar Exclusion**: Selective tracking of corporation hangars
- **Flexible Configuration**: Include/exclude hangars per operational needs
- **Cross-Platform**: Same exclusion rules apply to Upwell and POS reserves
- **User Control**: Easy checkbox interface in Settings
- **Documentation**: Clear explanation of exclusion use cases

#### User Experience
- **Consistent Interface**: POS pages match Upwell structure design language
- **Better Filtering**: Enhanced corporation and status filters
- **Improved Tables**: Better column organization and responsive design
- **Status Indicators**: Unified color scheme across all pages
- **Help Integration**: Context-sensitive help links throughout interface

### 🔧 Technical Changes

#### Database Schema
- **New Tables**:
  - `starbase_fuel_history`: POS fuel tracking (90-day retention)
  - `starbase_fuel_consumption`: POS consumption analytics
  - `starbase_fuel_reserves`: POS hangar reserve tracking
  - `structure_manager_settings`: Plugin configuration storage
- **New Columns**:
  - Added POS notification tracking fields to `corporation_starbases`
  - Added reserve tracking settings fields
  - Added notification status timestamps

#### New Artisan Commands
- `structure-manager:track-poses-fuel`: POS fuel tracking (runs every 10 minutes)
- `structure-manager:analyze-pos-consumption`: POS consumption analysis (runs daily)
- `structure-manager:notify-pos-fuel`: POS notification dispatcher (runs every 10 minutes)

#### Job Scheduling
- POS tracking: Every 10 minutes for real-time data
- POS analysis: Daily at 01:00 AM
- POS notifications: Every 10 minutes with intelligent cooldowns
- Upwell structures: Maintained at 1 hour tracking, 30-minute analysis

#### New Controllers
- `PosManagerController`: Handles POS dashboard and detail pages
- `SettingsController`: Manages plugin configuration with validation
- `FuelAlertController`: Enhanced for POS notification support

#### New Models
- `StarbaseFuelHistory`: POS fuel history tracking
- `StarbaseFuelConsumption`: POS consumption analytics
- `StarbaseFuelReserves`: POS hangar reserves
- `StructureManagerSettings`: Configuration management with caching

#### Helpers & Services
- `PosFuelCalculator`: Tower size, security space, and consumption calculations
- Enhanced `FuelConsumptionTracker`: Support for POS resource tracking
- Settings validation and sanitization service

### 📊 Performance & Data

#### Tracking Intervals
- **POS Tracking**: 10-minute intervals (6x per hour)
- **POS Analysis**: Daily comprehensive analysis
- **POS Notifications**: 10-minute check intervals
- **Upwell Tracking**: Maintained at 1-hour intervals
- **Upwell Analysis**: Maintained at 30-minute intervals
- **Reserve Tracking**: Hourly for all structure types

#### Data Retention
- **POS History**: 90 days (updated more frequently than Upwell)
- **Upwell History**: 6 months (unchanged)
- **Reserve History**: 3 months for all types (unchanged)
- **Consumption Data**: Matches respective history retention

#### Cache Management
- Settings cached for performance
- Automatic cache invalidation on updates
- Reserve exclusion query optimization

### 🐛 Bug Fixes

#### Notification System
- Fixed POS notification interval calculations
- Resolved status tracking field preservation in TrackPosesFuel job
- Corrected notification cooldown logic for status-based alerts
- Fixed critical stage reminder interval application
- Resolved final alert (1-hour) timing issues

#### UI/UX
- Fixed CSS compatibility issues across SeAT themes (default/jet)
- Resolved blade template structural issues causing help page errors
- Fixed responsive design issues on mobile devices
- Corrected color scheme inconsistencies

### 📝 Documentation Updates

#### New Documentation
- Complete POS management guide (installation, configuration, usage)
- Discord/Slack webhook setup instructions
- Settings page comprehensive documentation
- Notification system detailed explanation
- Hangar exclusion feature documentation
- POS troubleshooting guide (Issue #6)

#### Enhanced Documentation
- Updated FAQ with 5 new POS-related questions (Q12-Q15)
- Expanded command reference with POS commands
- Added notification system best practices
- Enhanced troubleshooting section
- Updated screenshots for new interface

### 🔄 Migration Notes

#### Automatic Migrations
All database changes are handled automatically via migrations. No manual intervention required.

#### Settings Migration
- Default settings are created automatically on first access
- Existing installations: Settings page will use defaults until customized
- No breaking changes to existing Upwell structure tracking

#### Data Compatibility
- Existing Upwell structure data remains unchanged
- POS data is tracked independently
- Reserve tracking respects new exclusion settings
- No data loss or corruption

### ⚠️ Breaking Changes

**None.** This release is fully backward compatible with previous versions.

### 🔮 Known Issues & Future Improvements

#### Known Limitations
- Webhook notifications currently support POSes only
- Upwell structure webhook notifications planned for v1.1.0+
- Hangar exclusion applies globally (cannot exclude per-structure)

---

# **Previous Updates / Related Enhancements**

## Version 1.0.7 — *October 2025*

**🧩 Maintenance & Fixes — *Refinements and Stability Improvements*** 

This update focuses on **cleaning up internal logic**, **removing redundant setup steps**, and **improving compatibility** with development environments.  
It doesn’t introduce new user-facing features, but it makes the plugin leaner, simpler, and easier to maintain.  

**🔧 Key Improvements**  
- **Simplified Schedule Seeder** — Now uses SeAT’s built-in service class instead of a custom implementation  
- **Removed Unnecessary Setup Command** — `structure-manager:setup` is no longer needed; registration is handled automatically  
- **Improved HTTPS Handling** — Fixed an issue where the plugin would force HTTPS and break local (HTTP) development environments  

**🤝 Contribution**

Special thanks to **@recursivetree** for identifying issues, refining setup flow, and improving plugin compatibility.  

---

## Version 1.0.6 — *October 2025*

**🌕 New Features — Metenox Moon Drill Support**

This update introduces full dual-fuel support for the new Metenox Moon Drills, expanding the plugin’s capabilities to track both Fuel Blocks and Magmatic Gas simultaneously.

**🔧 Key Additions**

* Dual Fuel System Tracking — Complete support for Metenox Moon Drills requiring both Fuel Blocks (120/day) and Magmatic Gas (4,800/day)  
* Limiting Factor Detection — Automatically determines which resource will deplete first  
* Magmatic Gas Reserve Tracking — Tracks magmatic gas stored in corporation hangars across all structures  
* Enhanced Critical Alerts — New purple "LIMITING" badges highlight which resource needs immediate attention  
* Dual Fuel Projections — Separate projections for fuel blocks and magmatic gas on detail pages  
* Improved Logistics Planning — Gas requirements are now included in hauling plans and logistics reports  
* Visual Indicators — Purple badges and icons throughout the interface for gas-related information

**🧩 Enhancements**

* Updated structure detail views with dual-fuel display and limiting factor visibility  
* Improved dark theme compatibility for new components  
* Expanded analytics to include magmatic gas consumption data

---

## Version 1.0.5 — *October 2025*

**Enhanced Structure Detail Page / Comprehensive Fuel Dashboard**

* Detailed consumption breakdown cards showing hourly, daily, weekly, monthly, and quarterly rates  
* Improved fuel projections with estimated blocks remaining, volume in m³, and precise time calculations  
* Historical analysis integration displaying fuel bay snapshot data and refuel event detection  
* Consumption anomaly alerts to identify potential service changes

**Visual Improvements**

* Enhanced dark theme support with better contrast and improved color palette  
* Service status indicators with clear online/offline visual display  
* Modern chart visualization with dark-themed gradients and improved tooltips  
* Better event tracking in fuel history table with change indicators and event badges

**User Experience**

* Clearer explanation of service-based calculations  
* Real-time consumption updates when services change  
* Better mobile responsiveness  
* Improved data presentation and readability

---

## Version 1.0.4 — *October 2025*

**Critical Bug Fix**

* **Fixed fuel consumption calculation for multi-service modules**
  * Previously calculated fuel consumption per service instead of per module
  * Structures with modules providing multiple services showed incorrect consumption rates

**Example Issue (Now Fixed)**

* **Standup Research Lab I** provides 3 services:
  * Blueprint Copying
  * Material Efficiency Research
  * Time Efficiency Research
* **OLD BUG**: Calculated as 3 separate modules = 27 blocks/hour ❌
* **NOW FIXED**: Correctly calculated as 1 module = 9 blocks/hour ✅

**Impact Examples**

* **Raitaru** with Research Lab + Invention Lab:
  * Before: ~36 blocks/hour (incorrect) ❌
  * After: **18 blocks/hour** (correct) ✅
* **Azbel** with Manufacturing Plant + Capital Shipyard:
  * Before: ~18 blocks/hour (incorrect) ❌
  * After: **27 blocks/hour** (correct) ✅

**Technical Changes**

* Added `SERVICE_TO_MODULE_MAP` constant mapping services to their source modules  
* Implemented proper module grouping to count each unique module only once  
* Updated `calculateFromActiveServices()` to group services by module before calculating fuel  
* Service names now use exact case-sensitive matching from EVE API

This fix ensures **accurate fuel consumption calculations** for all structures, especially those using Research Labs.

---

## Version 1.0.3 — *October 2025*

**Fixes**

* Fixed migration issue.

---

## Version 1.0.2 — *October 2025*

**Highlights**

* Added **Reserve Tracking** for corporation hangars and containers  
* Implemented **Automated Consumption Analysis** with hourly updates  
* Improved dashboard visuals and responsiveness  
* Added permissions: `structure-manager.view`, `structure-manager.admin`, `structure-manager.export`  
* Refined structure grouping and improved query efficiency  
* Minor bug fixes and ESI error handling improvements

---

## Version 1.0.1 — *October 2025*

**New Features**

* Introduced **Fuel Usage Analytics** with time-remaining prediction  
* Added manual Artisan commands for testing and diagnostics  
* Included full SeAT permission integration for granular role control  
* Added **automatic scheduling** of hourly and daily jobs (no cron setup needed)

**Fixes**

* Fixed inaccurate `fuel_expires` timestamps for newly anchored structures  
* Resolved caching issue causing delayed dashboard updates

---

## 🚀 Version 1.0.0 — *October 2025*

**Initial Release**

* Core structure tracking with automatic hourly fuel updates  
* Integration with SeAT’s job system and corporation asset sync  
* Dynamic dashboard showing fuel levels, time to depletion, and last refuel events  
* Configurable through SeAT’s permission system  
* Full support for multi-corporation SeAT installations

---

## 🔧 Development Notes

* Back-end processes are optimized for minimal performance impact  
* ESI polling is staggered to avoid hitting rate limits  
* History cleanup runs daily to maintain performance and data freshness

---

## 📦 Upcoming Features (Planned)

* Low-fuel alerts via Discord or SeAT notifications  
* Low stock reserves notifications  
* Alliance-level structure overview  
* Configurable data retention period via UI settings  
* POS support

---

For the latest updates, issues, or feature requests:  
👉 [github.com/MattFalahe/structure-manager](https://github.com/MattFalahe/structure-manager)

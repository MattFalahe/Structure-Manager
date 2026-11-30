<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seed the plugin.health notification category.
 *
 * The first category in a namespace of its own, because it is the only one
 * that is not about EVE. Everything else here reports something a structure
 * did; this reports something the plugin needs, which is a different audience
 * and usually a different channel: an admin wants it, a fleet channel does
 * not.
 *
 * It carries configuration the plugin is waiting on and anything wrong that
 * would otherwise only show to someone who opened the Diagnostics page. A
 * release that adds a decision says so here once, rather than hoping someone
 * reads the changelog.
 *
 * Enabled by default, but no webhook is auto-bound, so nothing is sent until
 * an operator binds it in the Notifications panel.
 */
class SeedStructureManagerPluginHealthCategory extends Migration
{
    private const NAMESPACE = 'plugin';
    private const KEY = 'health';

    public function up(): void
    {
        if (! Schema::hasTable('structure_manager_notification_categories')) {
            return;
        }

        $existing = DB::table('structure_manager_notification_categories')
            ->where('namespace', self::NAMESPACE)
            ->where('category_key', self::KEY)
            ->first();

        $now = now();

        $displayName = 'Plugin Health';
        // The column is string(255). Measured, with room left for an edit.
        $description = 'Structure Manager reporting on itself: configuration it is waiting on, '
            . 'and anything wrong that would otherwise only show on the Diagnostics page. '
            . 'Sent when the state changes, then weekly while anything is outstanding.';

        if ($existing) {
            // Leave whatever the operator configured. Only the fields they
            // would not have edited get refreshed.
            DB::table('structure_manager_notification_categories')
                ->where('id', $existing->id)
                ->update([
                    'display_name' => $displayName,
                    'description'  => $description,
                    'sort_order'   => 90,
                    'updated_at'   => $now,
                ]);

            return;
        }

        DB::table('structure_manager_notification_categories')->insert([
            'namespace'    => self::NAMESPACE,
            'category_key' => self::KEY,
            'display_name' => $displayName,
            'description'  => $description,
            'enabled'      => true,
            'role_mention' => null,
            'role_source'  => null,
            // Last, well clear of the EVE-event categories, so a later one
            // can still be slotted among them.
            'sort_order'   => 90,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('structure_manager_notification_categories')) {
            return;
        }

        $category = DB::table('structure_manager_notification_categories')
            ->where('namespace', self::NAMESPACE)
            ->where('category_key', self::KEY)
            ->first();

        if (! $category) {
            return;
        }

        if (Schema::hasTable('structure_manager_category_webhook')) {
            DB::table('structure_manager_category_webhook')
                ->where('category_id', $category->id)
                ->delete();
        }

        DB::table('structure_manager_notification_categories')
            ->where('id', $category->id)
            ->delete();
    }
}

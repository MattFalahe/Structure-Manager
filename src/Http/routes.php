<?php
use Illuminate\Support\Facades\Route;

Route::group([
    'namespace' => '\StructureManager\Http\Controllers',
    'middleware' => ['web', 'auth', 'locale'],
    'prefix' => 'structure-manager',
], function () {
    
    Route::get('/', [
        'as' => 'structure-manager.index',
        'uses' => 'StructureManagerController@index',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    Route::get('/data', [
        'as' => 'structure-manager.data',
        'uses' => 'StructureManagerController@getStructuresData',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    Route::get('/structure/{id}', [
        'as' => 'structure-manager.detail',
        'uses' => 'StructureManagerController@structureDetail',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    Route::get('/fuel-history/{id}', [
        'as' => 'structure-manager.fuel-history',
        'uses' => 'StructureManagerController@getFuelHistory',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    Route::post('/track-fuel', [
        'as' => 'structure-manager.track-fuel',
        'uses' => 'StructureManagerController@trackFuel',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // Critical Alerts - View
    Route::get('/critical-alerts', [
        'as' => 'structure-manager.critical-alerts',
        'uses' => 'FuelAlertController@criticalAlertsView',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // Critical Alerts - JSON Data
    Route::get('/critical-alerts-data', [
        'as' => 'structure-manager.critical-alerts-data',
        'uses' => 'FuelAlertController@getCriticalAlerts',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // Logistics Report - View
    Route::get('/logistics-report', [
        'as' => 'structure-manager.logistics-report',
        'uses' => 'FuelAlertController@logisticsReportView',
        'middleware' => 'can:structure-manager.view',
    ]);

    // Fuel Economics - View (requires Manager Core for pricing)
    Route::get('/economics', [
        'as' => 'structure-manager.economics.index',
        'uses' => 'EconomicsController@index',
        'middleware' => 'can:structure-manager.economics',
    ]);
    
    // Logistics Report - JSON Data
    Route::get('/logistics-data', [
        'as' => 'structure-manager.logistics-data',
        'uses' => 'FuelAlertController@getLogisticsReport',
        'middleware' => 'can:structure-manager.view',
    ]);

    Route::get('/fuel-analysis/{id}', [
        'as' => 'structure-manager.fuel-analysis',
        'uses' => 'StructureManagerController@getFuelAnalysis',
        'middleware' => 'can:structure-manager.view',
    ]);

    // Help & Documentation - View
    Route::get('/help', [
        'as' => 'structure-manager.help',
        'uses' => 'StructureManagerController@help',
        'middleware' => 'can:structure-manager.view',
    ]);

    // Fuel Reserves Management - View
    Route::get('/reserves', [
        'as' => 'structure-manager.reserves',
        'uses' => 'FuelReserveController@index',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // Fuel Reserves - JSON Data
    Route::get('/reserves-data', [
        'as' => 'structure-manager.reserves-data',
        'uses' => 'FuelReserveController@getReservesData',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // Refuel Events History
    Route::get('/refuel-history/{days?}', [
        'as' => 'structure-manager.refuel-history',
        'uses' => 'FuelReserveController@getRefuelHistory',
        'middleware' => 'can:structure-manager.view',
    ])->where('days', '[0-9]+');
    
    // Structure Reserve History
    Route::get('/structure-reserves/{id}', [
        'as' => 'structure-manager.structure-reserves',
        'uses' => 'FuelReserveController@getStructureReserveHistory',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // ============================================
    // POS (Player Owned Starbase) Management
    // ============================================
    
    // POS List View
    Route::get('/pos', [
        'as' => 'structure-manager.pos.index',
        'uses' => 'PosManagerController@index',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // POS Data - JSON
    Route::get('/pos/data', [
        'as' => 'structure-manager.pos.data',
        'uses' => 'PosManagerController@getPosesData',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // POS Detail View
    Route::get('/pos/{id}', [
        'as' => 'structure-manager.pos.detail',
        'uses' => 'PosManagerController@show',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // POS Critical Alerts - JSON
    Route::get('/pos/alerts/critical', [
        'as' => 'structure-manager.pos.alerts',
        'uses' => 'PosManagerController@getCriticalAlerts',
        'middleware' => 'can:structure-manager.view',
    ]);
    
    // ============================================
    // Settings
    // ============================================
    
    // Settings Page
    Route::get('/settings', [
        'as' => 'structure-manager.settings',
        'uses' => 'SettingsController@index',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Update Settings
    Route::post('/settings', [
        'as' => 'structure-manager.settings.update',
        'uses' => 'SettingsController@update',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Test Webhook (legacy route - supports both old single webhook and new specific webhook testing)
    Route::post('/settings/test-webhook', [
        'as' => 'structure-manager.settings.test-webhook',
        'uses' => 'SettingsController@testWebhook',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Reset Settings - POST only (destructive action requires CSRF token)
    Route::post('/settings/reset', [
        'as' => 'structure-manager.settings.reset',
        'uses' => 'SettingsController@reset',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // Which board events count as opsec-sensitive. Its own endpoint rather
    // than part of the settings form: see the controller for why writing
    // the row has to be deliberate.
    Route::post('/settings/sensitive-events', [
        'as'         => 'structure-manager.settings.sensitive-events',
        'uses'       => 'SettingsController@saveSensitiveEvents',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // Re-register pricing preference with Manager Core (Settings > Economics
    // > "Re-register now" button). Idempotent. Lives in the user-request
    // lifecycle, so it's guaranteed to run after every provider has booted
    // (the boot-time call can silently fail if SM boots before MC).
    Route::post('/settings/economics/re-register', [
        'as' => 'structure-manager.settings.economics.re-register',
        'uses' => 'SettingsController@reRegisterPricing',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // ============================================
    // Webhook Management (NEW)
    // ============================================
    
    // Add Webhook
    Route::post('/webhook/add', [
        'as' => 'structure-manager.webhook.add',
        'uses' => 'SettingsController@addWebhook',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Get Webhook (for editing)
    Route::get('/webhook/{id}', [
        'as' => 'structure-manager.webhook.get',
        'uses' => 'SettingsController@getWebhook',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Update Webhook
    Route::put('/webhook/{id}', [
        'as' => 'structure-manager.webhook.update',
        'uses' => 'SettingsController@updateWebhook',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Delete Webhook
    Route::delete('/webhook/{id}', [
        'as' => 'structure-manager.webhook.delete',
        'uses' => 'SettingsController@deleteWebhook',
        'middleware' => 'can:structure-manager.admin',
    ]);
    
    // Test Specific Webhook
    Route::post('/webhook/{id}/test', [
        'as' => 'structure-manager.webhook.test',
        'uses' => 'SettingsController@testWebhook',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // ============================================
    // Diagnostics (admin-only, read-only checks +
    // guarded dev-only test data generation)
    // ============================================

    Route::get('/diagnostic', [
        'as'         => 'structure-manager.diagnostic',
        'uses'       => 'DiagnosticController@index',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/poses', [
        'as'         => 'structure-manager.diagnostic.test-data.poses',
        'uses'       => 'DiagnosticController@generateTestPoses',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/metenox', [
        'as'         => 'structure-manager.diagnostic.test-data.metenox',
        'uses'       => 'DiagnosticController@generateTestMetenox',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/simulate', [
        'as'         => 'structure-manager.diagnostic.test-data.simulate',
        'uses'       => 'DiagnosticController@simulateConsumption',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/cleanup', [
        'as'         => 'structure-manager.diagnostic.test-data.cleanup',
        'uses'       => 'DiagnosticController@cleanupTestData',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // Test Notification Lab
    Route::post('/diagnostic/test-data/upwell-structures', [
        'as'         => 'structure-manager.diagnostic.test-data.upwell-structures',
        'uses'       => 'DiagnosticController@generateTestUpwellStructures',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/inject-notification', [
        'as'         => 'structure-manager.diagnostic.test-data.inject-notification',
        'uses'       => 'DiagnosticController@injectTestNotification',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/test-webhook', [
        'as'         => 'structure-manager.diagnostic.test-data.test-webhook',
        'uses'       => 'DiagnosticController@saveTestWebhookUrl',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::get('/diagnostic/test-data/state', [
        'as'         => 'structure-manager.diagnostic.test-data.state',
        'uses'       => 'DiagnosticController@testLabState',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/test-data/metenox-dual-fuel', [
        'as'         => 'structure-manager.diagnostic.test-data.metenox-dual-fuel',
        'uses'       => 'DiagnosticController@sendTestMetenoxDualFuelEmbed',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // Notification testing
    Route::post('/diagnostic/notify/upwell', [
        'as'         => 'structure-manager.diagnostic.notify.upwell',
        'uses'       => 'DiagnosticController@runUpwellNotificationCheck',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/notify/pos', [
        'as'         => 'structure-manager.diagnostic.notify.pos',
        'uses'       => 'DiagnosticController@runPosNotificationCheck',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/notify/esi-poll', [
        'as'         => 'structure-manager.diagnostic.notify.esi-poll',
        'uses'       => 'DiagnosticController@runEsiPollNow',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/diagnostic/notify/test-upwell-alert', [
        'as'         => 'structure-manager.diagnostic.notify.test-upwell-alert',
        'uses'       => 'DiagnosticController@sendTestUpwellAlert',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // ============================================
    // Structure Board (v2)
    // ============================================

    Route::get('/command-board', [
        'as'         => 'structure-manager.command-board.index',
        'uses'       => 'StructureBoardController@index',
        'middleware' => 'can:structure-manager.command-board.view',
    ]);

    Route::post('/command-board/op', [
        'as'         => 'structure-manager.command-board.op.store',
        'uses'       => 'StructureBoardController@storeManualOp',
        'middleware' => 'can:structure-manager.command-board.create',
    ]);

    Route::post('/command-board/{id}/dismiss', [
        'as'         => 'structure-manager.command-board.dismiss',
        'uses'       => 'StructureBoardController@dismiss',
        'middleware' => 'can:structure-manager.command-board.view',
    ])->where('id', '[0-9]+');

    Route::post('/command-board/{id}/undismiss', [
        'as'         => 'structure-manager.command-board.undismiss',
        'uses'       => 'StructureBoardController@undismiss',
        'middleware' => 'can:structure-manager.command-board.view',
    ])->where('id', '[0-9]+');

    Route::delete('/command-board/{id}', [
        'as'         => 'structure-manager.command-board.destroy',
        'uses'       => 'StructureBoardController@destroy',
        'middleware' => 'can:structure-manager.command-board.view',
    ])->where('id', '[0-9]+');

    // Bulk operations on the Structure Board. Both endpoints take an
    // `ids[]` array of timer IDs; the controller filters to ones the
    // current user is allowed to dismiss/delete and quietly skips the rest.
    Route::post('/command-board/bulk-dismiss', [
        'as'         => 'structure-manager.command-board.bulk-dismiss',
        'uses'       => 'StructureBoardController@bulkDismiss',
        'middleware' => 'can:structure-manager.command-board.view',
    ]);

    Route::delete('/command-board/bulk-destroy', [
        'as'         => 'structure-manager.command-board.bulk-destroy',
        'uses'       => 'StructureBoardController@bulkDestroy',
        'middleware' => 'can:structure-manager.command-board.view',
    ]);

    // NOTE: an external ICS / iCalendar feed was implemented here in
    // commit d8b816f (April 2026) and explicitly removed before the
    // v2.0.0 public release after an opsec review. Timer data is
    // tactical intelligence in EVE; calendar services have audit
    // access, subscription URLs leak, multi-device sync expands the
    // exposure surface. See Help & Documentation > Notifications >
    // "Operational Security" for the full reasoning. Do not re-add
    // this feature without revisiting the opsec section first. The
    // in-app monthly grid below + the existing Discord webhook
    // channels are the supported operator-controlled trust zones for
    // timer info; the future SeAT Broadcast calendar build will use
    // Manager Core EventBus events, not an ICS export.

    // Monthly grid view — alternative to the timeline. Same data, same
    // visibility filters; just laid out as a calendar grid for operators
    // who prefer that view shape. Defaults to the current month; ?month=YYYY-MM
    // navigates.
    Route::get('/command-board/grid', [
        'as'         => 'structure-manager.command-board.grid',
        'uses'       => 'StructureBoardController@calendarGrid',
        'middleware' => 'can:structure-manager.command-board.view',
    ]);

    // ESI Key Holder management moved to Manager Core v1.x.
    // When MC is installed, admins manage the shared key pool at
    //   route('manager-core.esi-key-pool.index')
    // When MC is absent, Structure Manager uses SeAT's native notification path
    // (character_notifications table) — no key holders required.

    // ============================================
    // Notifications (category/webhook matrix)
    // ============================================

    // Notifications page was folded into Settings as a sidebar section.
    // Keep the named route + URL working so existing bookmarks / inbound links
    // (sidebar entries, in-content references) land on the settings page with
    // the Notifications section pre-activated via the URL fragment.
    Route::get('/settings/notifications', function () {
        return redirect()->away(route('structure-manager.settings') . '#notifications');
    })
        ->name('structure-manager.notifications.index')
        ->middleware('can:structure-manager.admin');

    Route::post('/settings/notifications/category/{id}', [
        'as'         => 'structure-manager.notifications.category.update',
        'uses'       => 'NotificationController@updateCategory',
        'middleware' => 'can:structure-manager.admin',
    ])->where('id', '[0-9]+');

    Route::post('/settings/notifications/category/{categoryId}/bind/{webhookId}', [
        'as'         => 'structure-manager.notifications.binding.upsert',
        'uses'       => 'NotificationController@upsertBinding',
        'middleware' => 'can:structure-manager.admin',
    ])->where(['categoryId' => '[0-9]+', 'webhookId' => '[0-9]+']);

    Route::delete('/settings/notifications/category/{categoryId}/bind/{webhookId}', [
        'as'         => 'structure-manager.notifications.binding.remove',
        'uses'       => 'NotificationController@removeBinding',
        'middleware' => 'can:structure-manager.admin',
    ])->where(['categoryId' => '[0-9]+', 'webhookId' => '[0-9]+']);

    Route::post('/settings/notifications/category/{categoryId}/bind/{webhookId}/toggle', [
        'as'         => 'structure-manager.notifications.binding.toggle',
        'uses'       => 'NotificationController@toggleBinding',
        'middleware' => 'can:structure-manager.admin',
    ])->where(['categoryId' => '[0-9]+', 'webhookId' => '[0-9]+']);

    Route::get('/settings/notifications/roles', [
        'as'         => 'structure-manager.notifications.roles',
        'uses'       => 'NotificationController@listRoles',
        'middleware' => 'can:structure-manager.admin',
    ]);

    // ============================================
    // Doctrine Compliance
    // ============================================

    // Compliance comparison page (the sidebar entry). View-tier.
    Route::get('/compliance', [
        'as'         => 'structure-manager.compliance',
        'uses'       => 'ComplianceController@index',
        'middleware' => 'can:structure-manager.view',
    ]);

    // Manage doctrines (admin-tier) — list + the two global compliance settings.
    Route::get('/doctrines', [
        'as'         => 'structure-manager.doctrines.index',
        'uses'       => 'StructureDoctrineController@index',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::get('/doctrines/create', [
        'as'         => 'structure-manager.doctrines.create',
        'uses'       => 'StructureDoctrineController@create',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::post('/doctrines', [
        'as'         => 'structure-manager.doctrines.store',
        'uses'       => 'StructureDoctrineController@store',
        'middleware' => 'can:structure-manager.admin',
    ]);

    Route::get('/doctrines/{id}/edit', [
        'as'         => 'structure-manager.doctrines.edit',
        'uses'       => 'StructureDoctrineController@edit',
        'middleware' => 'can:structure-manager.admin',
    ])->where('id', '[0-9]+');

    Route::put('/doctrines/{id}', [
        'as'         => 'structure-manager.doctrines.update',
        'uses'       => 'StructureDoctrineController@update',
        'middleware' => 'can:structure-manager.admin',
    ])->where('id', '[0-9]+');

    Route::delete('/doctrines/{id}', [
        'as'         => 'structure-manager.doctrines.destroy',
        'uses'       => 'StructureDoctrineController@destroy',
        'middleware' => 'can:structure-manager.admin',
    ])->where('id', '[0-9]+');

    Route::post('/doctrines/settings', [
        'as'         => 'structure-manager.doctrines.settings',
        'uses'       => 'StructureDoctrineController@saveSettings',
        'middleware' => 'can:structure-manager.admin',
    ]);

});

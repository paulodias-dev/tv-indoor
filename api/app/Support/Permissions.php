<?php

namespace App\Support;

final class Permissions
{
    public const GLOBAL = [
        'clients.assign', 'clients.create', 'clients.update', 'clients.activate', 'clients.disable', 'clients.delete',
        'roles.global.manage', 'settings.global.manage', 'integrations.configure', 'brand.global.manage',
        'plans.create', 'plans.update', 'plans.duplicate', 'plans.disable', 'subscriptions.manage', 'subscriptions.migrate',
        'invoices.manage', 'payments.reconcile', 'fallback.manage', 'storage.global.view', 'retention.manage',
    ];

    public const SHARED = [
        'dashboard.view', 'alert.view', 'clients.view', 'billing_profile.view', 'billing_profile.update',
        'units.view', 'units.create', 'units.update', 'units.activate', 'units.disable', 'units.delete',
        'points.view', 'points.create', 'points.update', 'points.activate', 'points.disable', 'points.delete',
        'users.view', 'users.create', 'users.update', 'users.activate', 'users.disable', 'users.delete',
        'roles.view', 'roles.create', 'roles.update', 'roles.assign', 'access_hours.manage',
        'brand.client.manage', 'plans.view', 'subscriptions.view', 'invoices.view', 'invoices.pay',
        'ads.view', 'ads.create', 'ads.update', 'ads.preview', 'ads.publish', 'ads.pause', 'ads.play', 'ads.reorder', 'ads.archive', 'ads.delete',
        'media.view', 'media.upload', 'media.replace', 'media.archive', 'media.restore', 'media.download', 'media.backup', 'media.delete_permanently',
        'tv.view', 'tv.create', 'tv.update', 'tv.activate', 'tv.pair', 'tv.revoke', 'tv.disable', 'tv.delete', 'tv.play', 'tv.pause', 'tv.reorder', 'tv.sync', 'tv.monitor',
        'playback.view', 'reports.view', 'reports.export', 'audit.view', 'audit.export',
        'alert.read', 'alert.resolve',
    ];

    public static function all(): array
    {
        return [...self::GLOBAL, ...self::SHARED];
    }
}

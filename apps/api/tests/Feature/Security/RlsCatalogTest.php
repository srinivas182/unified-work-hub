<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * Sprint 31A (penetration test): the database itself proves every tenant
 * table is isolated, so a new table can't slip through without row-level
 * security. Exceptions are listed here with the reason.
 */

/** Tables with group_id but no row-level security, on purpose. */
const NO_RLS = [
    // Control plane and HQ: never on a cell's tenant connection.
    'cp_custom_hostnames' => 'control plane', 'cp_group_moves' => 'control plane', 'cp_finder_entries' => 'control plane', 'cp_groups' => 'control plane', 'cp_hosts' => 'control plane',
    'hq_billing_accounts' => 'HQ', 'hq_checkins' => 'HQ', 'hq_pilots' => 'HQ', 'hq_feature_overrides' => 'HQ', 'hq_feedback' => 'HQ', 'hq_invoices' => 'HQ', 'hq_rewards' => 'HQ', 'hq_subscriptions' => 'HQ', 'hq_subscription_addons' => 'HQ', 'hq_quarantines' => 'HQ', 'hq_abuse_reports' => 'HQ', 'hq_security_alerts' => 'HQ', 'hq_partner_ledger' => 'HQ', 'hq_partner_referrals' => 'HQ',
    // Looked up before a tenant is known (host, inbound address, sign-in tokens): hashed or routing data only.
    'domains' => 'host to group', 'inbox_routes' => 'inbound address to mailbox (secret hashed)', 'purchasing_invoice_addresses' => 'inbound address to company',
    'refresh_tokens' => 'hashed tokens', 'sign_in_handoffs' => 'hashed tokens', 'calendar_sync_routes' => 'provider push to connection', 'home_summary_routes' => 'when to send',
    'credits_groups' => 'which groups use credit',
    // Schedulers: an id, a group and a time, nothing else.
    'approval_checks' => 'scheduler', 'billing_reminders_due' => 'scheduler', 'billing_payment_checks' => 'scheduler', 'client_document_expiry' => 'scheduler', 'delivery_fleet_due' => 'scheduler',
    'devices_due' => 'scheduler', 'assets_due' => 'scheduler', 'bookings_due' => 'scheduler', 'contracts_due' => 'scheduler', 'compliance_due' => 'scheduler', 'property_lease_due' => 'scheduler', 'routing_checks' => 'scheduler', 'sales_reminders_due' => 'scheduler',
    'setup_demo_due' => 'scheduler', 'setup_nudge_due' => 'scheduler', 'target_checks' => 'scheduler', 'wf_wakeups' => 'scheduler',
    'work_key_date_due' => 'scheduler', 'work_recurring_due' => 'scheduler', 'acc_bank_feed_runs' => 'scheduler', 'billing_statement_due' => 'scheduler', 'acc_sync_runs' => 'scheduler', 'billing_recurring_due' => 'scheduler',
];

/** RLS tables not forced: a SECURITY DEFINER function (with a fixed search_path) runs as the owner. */
const NOT_FORCED = ['audit_events' => 'audit_prune()', 'audit_settings' => 'audit_prune()', 'chat_rooms' => 'chat_leave()', 'memberships' => 'identity_other_memberships()'];

/** @return list<object{relname: string, rls: bool, forced: bool, policies: int}> */
function groupTables(): array
{
    return DB::select("select c.relname, c.relrowsecurity as rls, c.relforcerowsecurity as forced,
            (select count(*) from pg_policy p where p.polrelid = c.oid and p.polname = 'tenant_isolation') as policies
        from pg_class c join pg_namespace n on n.oid = c.relnamespace
        where n.nspname = current_schema() and c.relkind = 'r'
          and exists (select 1 from information_schema.columns x where x.table_schema = n.nspname and x.table_name = c.relname and x.column_name = 'group_id')
        order by 1");
}

it('has row-level security on every table with a group, apart from the listed ones', function (): void {
    $missing = collect(groupTables())->filter(fn (object $t): bool => ! $t->rls && ! array_key_exists($t->relname, NO_RLS))->pluck('relname')->all();
    expect($missing)->toBe([]);
});

it('forces row-level security and isolates by group on every protected table', function (): void {
    $tables = collect(groupTables())->filter(fn (object $t): bool => (bool) $t->rls);
    expect($tables->count())->toBeGreaterThan(120)
        ->and($tables->filter(fn (object $t): bool => ! $t->forced && ! array_key_exists($t->relname, NOT_FORCED))->pluck('relname')->all())->toBe([])
        ->and($tables->filter(fn (object $t): bool => (int) $t->policies === 0)->pluck('relname')->all())->toBe([]);
});

it('keeps the exception list honest: every listed table exists and still has a group', function (): void {
    $names = collect(groupTables())->pluck('relname')->all();
    expect(array_values(array_diff(array_keys(NO_RLS + NOT_FORCED), $names)))->toBe([]);
});

it('gives SECURITY DEFINER functions a fixed search path', function (): void {
    $loose = DB::select("select p.proname from pg_proc p join pg_namespace n on n.oid = p.pronamespace
        where n.nspname = current_schema() and p.prosecdef and not exists (select 1 from unnest(coalesce(p.proconfig, '{}')) c where c like 'search_path=%')");
    expect(array_column($loose, 'proname'))->toBe([]);
});

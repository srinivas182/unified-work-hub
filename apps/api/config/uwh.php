<?php

declare(strict_types=1);

/*
 * Unified Work Hub platform settings. Secrets come from the environment only.
 */
return [

    /*
     | What this deployment runs: `cell` (customer workloads) or `control-plane`
     | (directory, billing, releases). See ADR-0015.
     */
    'role' => env('UWH_ROLE', 'cell'),

    // Tests only: migrate every module's tables, whatever the role.
    'load_all_migrations' => (bool) env('UWH_LOAD_ALL_MIGRATIONS', false),

    /*
     | This cell's identifier, e.g. `za-1`. Must match the cell in the signed
     | tenant header.
     */
    'cell' => env('UWH_CELL', 'local-1'),

    /*
     | Every group gets `{slug}.{platform_domain}`. The shared address for
     | sign-up and "find my workspace" is `app.{platform_domain}`.
     */
    'platform_domain' => env('UWH_PLATFORM_DOMAIN', 'uwh.localhost'),

    /*
     | Links in emails point at the web app on each workspace's address.
     | Local development: http and the Vite port.
     */
    'web' => [
        'scheme' => env('UWH_WEB_SCHEME', 'https'),
        'port' => env('UWH_WEB_PORT'),
    ],

    'edge' => [
        // Production must require the signed tenant header from Cloudflare (ADR-0016).
        'require_signature' => (bool) env('UWH_EDGE_REQUIRE_SIGNATURE', env('APP_ENV') === 'production'),
        'key' => env('UWH_EDGE_KEY'),
        'header' => 'X-UWH-Tenant',
        'max_age_seconds' => 300,
        // Control plane only: where web address routes are published (Workers KV).
        'cloudflare' => [
            'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
            // Zone that holds customers' custom hostnames (Cloudflare for SaaS).
            'zone_id' => env('CLOUDFLARE_ZONE_ID'),
            'kv_namespace_id' => env('CLOUDFLARE_ROUTES_KV_ID'),
            'api_token' => env('CLOUDFLARE_API_TOKEN'),
        ],
    ],

    'control_plane' => [
        'url' => env('UWH_CONTROL_PLANE_URL', 'http://localhost:8001'),
        // Shared secret for signed requests between this cell and the control plane.
        'key' => env('UWH_CONTROL_PLANE_KEY'),
        // Control plane only: key for hashing emails and cell numbers in the workspace finder.
        'finder_key' => env('UWH_FINDER_KEY'),
    ],

    /*
     | Terms a company may rename (ADR-0008: wording is data). Keys match the
     | web and mobile i18n keys in @uwh/i18n; values are the defaults.
     */
    'wording_terms' => [
        'job.singular' => 'job',
        'job.plural' => 'jobs',
        'client.singular' => 'client',
        'client.plural' => 'clients',
        'supplier.singular' => 'supplier',
        'supplier.plural' => 'suppliers',
        'approval.singular' => 'approval',
        'approval.plural' => 'approvals',
        'team.singular' => 'team',
        'team.plural' => 'teams',
    ],

    'branding' => [
        // Brand assets (logos) are public by design (ADR-0018): this disk is public-read.
        'disk' => env('UWH_BRAND_DISK', 'brand'),
        'logo_max_kb' => 2048,
        'logo_max_px' => 512,
    ],

    'custom_domains' => [
        // Customers point their domain here with a CNAME (Cloudflare for SaaS fallback origin).
        'cname_target' => env('UWH_CUSTOM_DOMAIN_TARGET', 'customers.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost')),
    ],

    // Audit log (ADR-0020). Groups can choose 90 days to 7 years; IP addresses
    // and devices are kept only as long as the event (POPIA, see docs/security/popia.md).
    'audit' => [
        'retention_days' => (int) env('UWH_AUDIT_RETENTION_DAYS', 365),
        'min_retention_days' => 90,
        'max_retention_days' => 2555,
    ],

    // Background health (GET /api/v1/health/background), for uptime alerts.
    'health' => [
        'scheduler_stale_seconds' => 300,
        'queue_backlog_max' => (int) env('UWH_QUEUE_BACKLOG_MAX', 1000),
    ],

    // Jobs (ADR-0022). Files are private; production uses object storage (s3).
    'work' => [
        'attachments_disk' => env('UWH_ATTACHMENTS_DISK', 'local'),
    ],

    // Unified inbox (ADR-0023). Provider app credentials come from the environment only.
    'inbox' => [
        // Forwarding addresses: {workspace slug}.{token}@{inbound_domain} (Cloudflare Email Routing -> edge -> cell).
        'inbound_domain' => env('UWH_INBOUND_DOMAIN', 'in.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost')),
        'attachments_disk' => env('UWH_INBOX_ATTACHMENTS_DISK', env('UWH_ATTACHMENTS_DISK', 'local')),
        'max_message_mb' => 25,
        // First sync of a newly connected mailbox brings in this many days of mail.
        'initial_sync_days' => 3,
        'sync_every_minutes' => 2,
        // Registered with Microsoft and Google: one fixed address on the shared app host,
        // which hands the browser back to the workspace that started the connection.
        'oauth_redirect' => env('UWH_INBOX_OAUTH_REDIRECT', 'https://app.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost').'/api/v1/inbox/oauth/relay'),
        'microsoft' => [
            'client_id' => env('UWH_MICROSOFT_CLIENT_ID'),
            'client_secret' => env('UWH_MICROSOFT_CLIENT_SECRET'),
            'tenant' => env('UWH_MICROSOFT_TENANT', 'common'),
        ],
        'google' => [
            'client_id' => env('UWH_GOOGLE_CLIENT_ID'),
            'client_secret' => env('UWH_GOOGLE_CLIENT_SECRET'),
        ],
        // WhatsApp Business Platform, Cloud API (ADR-0024): our one Meta app.
        'whatsapp' => [
            'graph_version' => env('UWH_WHATSAPP_GRAPH_VERSION', 'v24.0'),
            'app_secret' => env('UWH_WHATSAPP_APP_SECRET'),
            'verify_token' => env('UWH_WHATSAPP_VERIFY_TOKEN'),
            'window_hours' => 24,
            // Template used to reach someone with buttons outside the 24-hour window
            // (e.g. approvals). Each group creates it in WhatsApp Manager with two quick-reply buttons.
            'action_template' => env('UWH_WHATSAPP_ACTION_TEMPLATE', 'uwh_approval_request'),
            'action_template_language' => env('UWH_WHATSAPP_ACTION_TEMPLATE_LANGUAGE', 'en'),
        ],
    ],

    // Approvals (ADR-0026).
    'approvals' => [
        'link_days' => 7,
        'check_every_minutes' => 5,
    ],

    // Time targets and escalation (ADR-0026).
    'targets' => [
        'timezone' => 'Africa/Johannesburg',
        // One-off national days declared by the President (e.g. election days), on top of the Public Holidays Act.
        'declared_holidays' => ['2024-05-29'],
    ],

    // Calendar (ADR-0025). Uses the same Microsoft and Google apps as the inbox.
    'calendar' => [
        'oauth_redirect' => env('UWH_CALENDAR_OAUTH_REDIRECT', 'https://app.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost').'/api/v1/calendar/oauth/relay'),
        'sync_every_minutes' => 5,
        // Busy times and changes are read this far around today.
        'sync_past_days' => 7,
        'sync_future_days' => 90,
        'deadline_days' => 60,
    ],

    // Documents and e-signatures (ADR-0025). Files are private.
    'documents' => [
        'disk' => env('UWH_DOCUMENTS_DISK', env('UWH_ATTACHMENTS_DISK', 'local')),
        'signing_days' => 14,
        'code_minutes' => 10,
    ],

    // Push notifications to phones through Expo (optional access token for Expo's enhanced security).
    'push' => [
        'expo_access_token' => env('UWH_EXPO_ACCESS_TOKEN'),
    ],

    'identity' => [
        'invitation_days' => 7,
        'mobile_access_minutes' => 15, // keep in step with sanctum.expiration
        'mobile_refresh_days' => 30,
        'handoff_seconds' => 120,
        'password_min_length' => 12,
        // Invite links can't let people in automatically for these domains: anyone can get an address there.
        'public_email_domains' => [
            'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'yahoo.com', 'ymail.com',
            'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'zoho.com',
            'yandex.com', 'webmail.co.za', 'mweb.co.za', 'telkomsa.net', 'vodamail.co.za', 'iafrica.com', 'lantic.net', 'afrihost.co.za',
        ],
    ],
];

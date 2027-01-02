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

    // Sprint 54B (ADR-0152): daily caps against spam, phishing and runaway AI bills.
    'sending' => [
        'daily_limit' => (int) env('UWH_EMAIL_DAILY_LIMIT', 5000),
        'new_daily_limit' => (int) env('UWH_EMAIL_NEW_DAILY_LIMIT', 300),
    ],

    // Sprint 54D (ADR-0154): where security alerts go: the control plane (default), or `local` (tests, one-box development).
    'security_alerts' => env('UWH_SECURITY_ALERTS', 'control-plane'),

    // Sprint 54C (ADR-0153): the key that wraps each workspace's own data key.
    // 32 random bytes, base64. Kept outside the database and apart from APP_KEY.
    'keys' => [
        'data_kek' => env('UWH_DATA_KEK', ''),
    ],

    // Sprint 54C (ADR-0153): ClamAV checks every uploaded file and email attachment.
    'files' => [
        'clamav_host' => env('UWH_CLAMAV_HOST', ''),
        'clamav_port' => (int) env('UWH_CLAMAV_PORT', 3310),
        'clamav_timeout' => (float) env('UWH_CLAMAV_TIMEOUT', 30),
    ],

    // HQ signs out after this many minutes without activity (Sprint 54A-2).
    'hq_idle_minutes' => (int) env('UWH_HQ_IDLE_MINUTES', 30),

    /*
     | Links in emails point at the web app on each workspace's address.
     | Local development: http and the Vite port.
     */
    'web' => [
        'scheme' => env('UWH_WEB_SCHEME', 'https'),
        'port' => env('UWH_WEB_PORT'),
    ],

    /*
     | Cells made on demand (Sprint 47A, ADR-0133): where a new cell is reached,
     | the regions we can build in, and the sizes HQ picks from. Sizes match
     | infra/terraform/environments/cell.
     */
    'cells' => [
        // Sprint 47A-3: workspaces each shared cell is built for (100,000-group design: 50 cells), and when it closes to sign-ups.
        'capacity_groups' => (int) env('UWH_CELL_CAPACITY_GROUPS', 2000),
        'close_at' => 0.9,
        'origin_pattern' => env('UWH_CELL_ORIGIN_PATTERN', 'https://%s.cells.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost')),
        // Sprint 48A (ADR-0139): regions inside South Africa, where POPIA section 72 doesn't apply.
        'in_country_regions' => ['jnb1', 'af-south-1', 'southafricanorth', 'southafricawest', 'africa-south1'],
        // Sprint 48A: when true, sign-ups only go to cells with every hosting safeguard confirmed (switched on at launch).
        'require_safeguards' => (bool) env('UWH_REQUIRE_SAFEGUARDS', false),
        'regions' => [
            'fra1' => 'Frankfurt, Germany (for now, until a South African region)',
        ],
        'sizes' => [
            'small' => ['name' => 'Small', 'for' => 'Up to 500 people', 'nodes' => '2 to 4 servers (2 CPU, 4 GB)', 'database' => '2 CPU, 4 GB, standby copy'],
            'medium' => ['name' => 'Medium', 'for' => 'Up to 3,000 people', 'nodes' => '3 to 8 servers (4 CPU, 8 GB)', 'database' => '4 CPU, 8 GB, standby copy'],
            'large' => ['name' => 'Large', 'for' => 'Up to 15,000 people', 'nodes' => '3 to 15 servers (8 CPU, 16 GB)', 'database' => '8 CPU, 32 GB, standby copy'],
        ],
    ],

    // Sprint 54A (ADR-0150): Cloudflare Turnstile, the human check. HQ sets the keys.
    'human_check' => [
        'site_key' => env('UWH_TURNSTILE_SITE_KEY', ''),
        'secret' => env('UWH_TURNSTILE_SECRET', ''),
    ],

    'edge' => [
        // Production must require the signed tenant header from Cloudflare (ADR-0016).
        'require_signature' => (bool) env('UWH_EDGE_REQUIRE_SIGNATURE', env('APP_ENV') === 'production'),
        'key' => env('UWH_EDGE_KEY'),
        // Sprint 54A (ADR-0150): only requests that came through the edge, with the visitor's address signed.
        'require_client' => (bool) env('UWH_EDGE_REQUIRE_CLIENT', env('APP_ENV') === 'production'),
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
        'quote.singular' => 'quote',
        'quote.plural' => 'quotes',
        'visit.singular' => 'site visit',
        'visit.plural' => 'site visits',
    ],

    // Ready-made wording for common industries (Sprint 15). Companies pick one and change any word.
    'wording_presets' => [
        'it-services' => ['name' => 'IT services', 'terms' => ['job.singular' => 'ticket', 'job.plural' => 'tickets', 'visit.singular' => 'call-out', 'visit.plural' => 'call-outs']],
        'legal' => ['name' => 'Legal and professional services', 'terms' => ['job.singular' => 'matter', 'job.plural' => 'matters', 'quote.singular' => 'fee estimate', 'quote.plural' => 'fee estimates', 'visit.singular' => 'consultation', 'visit.plural' => 'consultations']],
        'construction' => ['name' => 'Construction', 'terms' => ['job.singular' => 'project', 'job.plural' => 'projects', 'client.singular' => 'client', 'supplier.singular' => 'subcontractor', 'supplier.plural' => 'subcontractors']],
        'property' => ['name' => 'Property management', 'terms' => ['job.singular' => 'work order', 'job.plural' => 'work orders', 'client.singular' => 'tenant', 'client.plural' => 'tenants', 'visit.singular' => 'inspection', 'visit.plural' => 'inspections']],
        'logistics' => ['name' => 'Transport and logistics', 'terms' => ['job.singular' => 'load', 'job.plural' => 'loads', 'client.singular' => 'customer', 'client.plural' => 'customers', 'visit.singular' => 'collection', 'visit.plural' => 'collections']],
        // Sprint 44C: five more industries.
        'retail' => ['name' => 'Retail', 'terms' => ['job.singular' => 'task', 'job.plural' => 'tasks', 'client.singular' => 'customer', 'client.plural' => 'customers']],
        'hospitality' => ['name' => 'Restaurants and hospitality', 'terms' => ['job.singular' => 'task', 'job.plural' => 'tasks', 'client.singular' => 'guest', 'client.plural' => 'guests', 'visit.singular' => 'booking', 'visit.plural' => 'bookings']],
        'healthcare' => ['name' => 'Healthcare practices', 'terms' => ['client.singular' => 'patient', 'client.plural' => 'patients', 'visit.singular' => 'appointment', 'visit.plural' => 'appointments']],
        'education' => ['name' => 'Schools and training', 'terms' => ['job.singular' => 'task', 'job.plural' => 'tasks', 'client.singular' => 'parent', 'client.plural' => 'parents', 'visit.singular' => 'meeting', 'visit.plural' => 'meetings']],
        'manufacturing' => ['name' => 'Manufacturing', 'terms' => ['job.singular' => 'work order', 'job.plural' => 'work orders', 'client.singular' => 'customer', 'client.plural' => 'customers']],
        'wholesale' => ['name' => 'Wholesale and distribution', 'terms' => ['job.singular' => 'order', 'job.plural' => 'orders', 'client.singular' => 'customer', 'client.plural' => 'customers']],
        'security' => ['name' => 'Security services', 'terms' => ['job.singular' => 'incident', 'job.plural' => 'incidents', 'client.singular' => 'client', 'visit.singular' => 'site visit', 'visit.plural' => 'site visits']],
        'facilities' => ['name' => 'Facilities and cleaning', 'terms' => ['job.singular' => 'work order', 'job.plural' => 'work orders', 'client.singular' => 'client', 'visit.singular' => 'site visit', 'visit.plural' => 'site visits']],
        'agriculture' => ['name' => 'Farming and agriculture', 'terms' => ['job.singular' => 'task', 'job.plural' => 'tasks', 'client.singular' => 'buyer', 'client.plural' => 'buyers']],
        'solar' => ['name' => 'Solar and electrical installers', 'terms' => ['job.singular' => 'install', 'job.plural' => 'installs', 'client.singular' => 'customer', 'client.plural' => 'customers', 'visit.singular' => 'site visit', 'visit.plural' => 'site visits']],
    ],

    // Industry packs (ADR-0032): what a new company of each kind usually needs.
    // HQ's template studio can publish newer versions; these are the built-in defaults.
    'industry_packs' => [
        'it-services' => [
            'name' => 'IT support and networks',
            'industry' => 'IT and software services',
            'description' => 'Computers, Wi-Fi, networks, printers, servers and support contracts.',
            'words' => ['it', 'computer', 'computers', 'laptop', 'network', 'networks', 'networking', 'wi-fi', 'wifi', 'printer', 'server', 'support', 'cctv', 'fibre', 'technician'],
            'wording' => 'it-services',
            'job_types' => [
                ['name' => 'Support ticket', 'statuses' => null, 'fields' => [
                    ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => true],
                    ['key' => 'contract', 'label' => 'Support contract', 'type' => 'select', 'required' => false, 'options' => ['Gold', 'Silver', 'Pay as you go']],
                    ['key' => 'after_hours', 'label' => 'After-hours call-out', 'type' => 'checkbox', 'required' => false],
                ]],
                ['name' => 'Project', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'quote_amount', 'label' => 'Quote amount', 'type' => 'money', 'required' => false],
                    ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry', 'big-quote'],
            // Sprint 28C (v2): client devices, support contracts with hours and time targets, maintenance visits, the service desk.
            'modules' => ['devices', 'desk'],
            'first_steps' => [
                ['action' => 'devices.device.saved', 'label' => 'Add a client’s devices', 'link' => '/clients'],
                ['action' => 'devices.contract.saved', 'label' => 'Set up their support contract', 'link' => '/clients'],
                ['action' => 'devices.device.linked', 'label' => 'Link a ticket to a device', 'link' => '/desk'],
                ['action' => 'billing.invoice.created', 'label' => 'Bill the month', 'link' => '/invoices'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Leads the technicians and handles escalations'],
                ['role' => 'staff', 'why' => 'Technicians who do the work, often on their phones'],
                ['role' => 'finance', 'why' => 'Quotes, invoices and approvals'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['wi-fi', 'wifi', 'network', 'printer', 'laptop', 'computer', 'server', 'cctv'],
        ],
        'software' => [
            'name' => 'Apps and software',
            'industry' => 'IT and software services',
            'description' => 'Mobile apps, websites, software projects, hosting and maintenance.',
            'words' => ['app', 'apps', 'website', 'websites', 'software', 'developer', 'developers', 'mobile', 'web', 'platform', 'saas', 'code', 'design'],
            'wording' => null,
            'job_types' => [
                ['name' => 'Change request', 'statuses' => null, 'fields' => [
                    ['key' => 'product', 'label' => 'App or website', 'type' => 'text', 'required' => true],
                    ['key' => 'environment', 'label' => 'Where', 'type' => 'select', 'required' => false, 'options' => ['Live', 'Test', 'Both']],
                ]],
                ['name' => 'Project', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'quote_amount', 'label' => 'Quote amount', 'type' => 'money', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'big-quote'],
            'roles' => [
                ['role' => 'job_lead', 'why' => 'Project leads who plan and check the work'],
                ['role' => 'staff', 'why' => 'Developers and designers'],
            ],
            'dashboard' => 'team',
            'routing_words' => ['app', 'website', 'software', 'mobile'],
        ],
        'legal' => [
            'name' => 'Professional services: attorneys, accountants and consultants',
            'industry' => 'Professional services',
            'description' => 'Matters with key dates (SARS, prescription, court) and reminders, FICA documents from clients, time and one-step billing by the hour, fixed fee or retainer.',
            'not_included' => 'Trust accounting isn’t included yet: keep your trust account in your accounting system.',
            'first_steps' => [
                ['action' => 'setup.company.applied', 'label' => 'Set up from the pack', 'link' => '/setup'],
                ['action' => 'work.job.created', 'label' => 'Open your first matter', 'link' => '/jobs'],
                ['action' => 'work.key_date.added', 'label' => 'Add a key date (court, SARS or prescription)', 'link' => '/key-dates'],
                ['action' => 'clients.documents.requested', 'label' => 'Ask a client for FICA documents', 'link' => '/clients'],
                ['action' => 'billing.invoice.created', 'label' => 'Bill a matter', 'link' => '/invoices'],
            ],
            'words' => ['legal', 'law', 'attorney', 'attorneys', 'lawyer', 'firm', 'accounting', 'accountant', 'accountants', 'bookkeeping', 'bookkeeper', 'audit', 'consulting', 'consultant', 'advice', 'tax', 'sars', 'conveyancing', 'practice'],
            'wording' => 'legal',
            'job_types' => [
                ['name' => 'Matter', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'matter_type', 'label' => 'Type of matter', 'type' => 'select', 'required' => false, 'options' => ['Litigation', 'Contract', 'Conveyancing', 'Estate', 'Labour', 'Family', 'Corporate', 'Other']],
                    ['key' => 'quote_amount', 'label' => 'Fee estimate', 'type' => 'money', 'required' => false],
                    ['key' => 'other_party', 'label' => 'Other party', 'type' => 'text', 'required' => false],
                ]],
                ['name' => 'Tax and compliance', 'statuses' => null, 'fields' => [
                    ['key' => 'tax_number', 'label' => 'Tax number', 'type' => 'text', 'required' => false],
                    ['key' => 'period', 'label' => 'Tax year or period', 'type' => 'text', 'required' => false],
                    ['key' => 'service', 'label' => 'Service', 'type' => 'select', 'required' => false, 'options' => ['Income tax return', 'Provisional tax', 'VAT', 'Payroll (EMP201/EMP501)', 'Annual financial statements', 'CIPC annual return', 'Bookkeeping']],
                ]],
                ['name' => 'Consultation', 'statuses' => null, 'fields' => [
                    ['key' => 'topic', 'label' => 'Topic', 'type' => 'text', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'big-quote'],
            'roles' => [
                ['role' => 'job_lead', 'why' => 'Partners or managers responsible for matters'],
                ['role' => 'staff', 'why' => 'Associates, clerks and assistants who log time'],
                ['role' => 'finance', 'why' => 'Billing, and FICA documents from clients'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['legal', 'contract', 'tax', 'audit', 'sars', 'vat', 'estate', 'divorce', 'transfer'],
        ],
        'construction' => [
            'name' => 'Construction: builders and contractors',
            'industry' => 'Construction',
            'description' => 'Projects with variations the client approves on WhatsApp, daily site logs from a phone (also without signal), snag lists signed off by the client, and safety inspections.',
            'not_included' => 'Drawings and RFIs aren’t included yet: keep drawings in Documents on the job.',
            'first_steps' => [
                ['action' => 'setup.company.applied', 'label' => 'Set up from the pack', 'link' => '/setup'],
                ['action' => 'work.job.created', 'label' => 'Add your first project', 'link' => '/jobs'],
                ['action' => 'site.log.added', 'label' => 'Fill in a site log from your phone', 'link' => '/jobs'],
                ['action' => 'site.variation.approved', 'label' => 'Get a variation approved on WhatsApp', 'link' => '/jobs'],
                ['action' => 'site.snag.added', 'label' => 'Add a snag with a photo', 'link' => '/jobs'],
                ['action' => 'site.variations.invoiced', 'label' => 'Put approved variations on an invoice', 'link' => '/invoices'],
            ],
            'modules' => ['site'],
            'words' => ['construction', 'building', 'builder', 'builders', 'site', 'sites', 'renovation', 'renovations', 'plumbing', 'electrical', 'contractor', 'contractors', 'subcontractor', 'civil', 'roofing', 'paving', 'extensions', 'tiling'],
            'wording' => 'construction',
            'job_types' => [
                ['name' => 'Project', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'site', 'label' => 'Site address', 'type' => 'text', 'required' => true],
                    ['key' => 'quote_amount', 'label' => 'Contract amount', 'type' => 'money', 'required' => false],
                    ['key' => 'retention', 'label' => 'Retention held (%)', 'type' => 'number', 'required' => false],
                ]],
                ['name' => 'Call-out', 'statuses' => null, 'fields' => [
                    ['key' => 'site', 'label' => 'Site address', 'type' => 'text', 'required' => true],
                ]],
            ],
            'workflows' => ['urgent-job', 'big-quote'],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Site managers and foremen: variations, logs, snags'],
                ['role' => 'staff', 'why' => 'Teams on site: logs, snags and safety on their phones'],
                ['role' => 'finance', 'why' => 'Quotes, variations to invoice, purchases and payments'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['building', 'renovation', 'plumbing', 'electrical', 'roof', 'leak', 'paving'],
        ],
        'property' => [
            'name' => 'Property management',
            'industry' => 'Property management',
            'description' => 'Tenants, work orders, inspections and maintenance.',
            'words' => ['property', 'properties', 'tenant', 'tenants', 'rental', 'rentals', 'landlord', 'estate', 'maintenance', 'inspection', 'units', 'complex'],
            'wording' => 'property',
            'job_types' => [
                ['name' => 'Work order', 'statuses' => null, 'fields' => [
                    ['key' => 'unit', 'label' => 'Unit', 'type' => 'text', 'required' => true],
                    ['key' => 'tenant_phone', 'label' => 'Tenant cell number', 'type' => 'phone', 'required' => false],
                ]],
                ['name' => 'Inspection', 'statuses' => null, 'fields' => [['key' => 'unit', 'label' => 'Unit', 'type' => 'text', 'required' => true]]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry'],
            // Sprint 28A: units, leases, contractor repairs with owner approval, signed inspections.
            'modules' => ['property', 'desk'],
            'not_included' => ['Rent collection and trust accounting (use PayProp or your accounting system)'],
            'first_steps' => [
                ['action' => 'property.unit.saved', 'label' => 'Add a unit and its owner', 'link' => '/properties'],
                ['action' => 'property.lease.saved', 'label' => 'Add the lease', 'link' => '/properties'],
                ['action' => 'property.repair.asked', 'label' => 'Send a repair to a contractor', 'link' => '/jobs'],
                ['action' => 'property.repair.fixed', 'label' => 'A contractor marks a repair fixed', 'link' => '/jobs'],
                ['action' => 'property.inspection.signed', 'label' => 'Sign an inspection with a tenant', 'link' => '/properties'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Property managers'],
                ['role' => 'staff', 'why' => 'Maintenance teams'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['tenant', 'leak', 'maintenance', 'inspection'],
        ],
        'logistics' => [
            'name' => 'Transport and logistics',
            'industry' => 'Transport and logistics',
            'description' => 'Loads, collections, deliveries and drivers.',
            'words' => ['transport', 'logistics', 'delivery', 'deliveries', 'courier', 'trucks', 'truck', 'fleet', 'freight', 'driver', 'drivers', 'collection', 'warehouse'],
            'wording' => 'logistics',
            'job_types' => [
                ['name' => 'Load', 'statuses' => null, 'fields' => [
                    ['key' => 'pickup', 'label' => 'Collect from', 'type' => 'text', 'required' => true],
                    ['key' => 'dropoff', 'label' => 'Deliver to', 'type' => 'text', 'required' => true],
                    ['key' => 'quote_amount', 'label' => 'Rate', 'type' => 'money', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry'],
            // Sprint 28B: dispatch board and proof of collection and delivery from the driver's phone.
            'modules' => ['delivery'],
            'not_included' => ['Route optimisation by distance (needs a maps connection)', 'Fuel cards and tolls'],
            'first_steps' => [
                ['action' => 'work.job.created', 'label' => 'Add your first load', 'link' => '/jobs'],
                ['action' => 'delivery.stop.added', 'label' => 'Add its collection and delivery', 'link' => '/jobs'],
                ['action' => 'delivery.stop.assigned', 'label' => 'Give the stops to a driver', 'link' => '/dispatch'],
                ['action' => 'delivery.stop.done', 'label' => 'A driver delivers with proof', 'link' => '/dispatch'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Dispatchers'],
                ['role' => 'staff', 'why' => 'Drivers'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['delivery', 'collection', 'courier', 'load'],
        ],
        // Sprint 44C (ADR-0126): starter templates batch 1. Each switches on what the industry
        // uses and adds its ready-made compliance checks (keys from the Compliance library).
        'retail' => [
            'name' => 'Retail shops',
            'industry' => 'Retail',
            'description' => 'Stock, ordering from suppliers, store checks and the team on the floor.',
            'words' => ['shop', 'shops', 'store', 'stores', 'retail', 'boutique', 'spaza', 'pharmacy', 'hardware', 'clothing', 'till', 'stock', 'branch', 'branches'],
            'wording' => 'retail',
            'job_types' => [
                ['name' => 'Store task', 'statuses' => null, 'fields' => [
                    ['key' => 'area', 'label' => 'Where in the store', 'type' => 'select', 'required' => false, 'options' => ['Shop floor', 'Storeroom', 'Tills', 'Outside']],
                ]],
                ['name' => 'Customer return', 'statuses' => null, 'fields' => [
                    ['key' => 'slip', 'label' => 'Till slip number', 'type' => 'text', 'required' => false],
                    ['key' => 'item', 'label' => 'What was returned', 'type' => 'text', 'required' => true],
                    ['key' => 'customer_phone', 'label' => 'Customer cell number', 'type' => 'phone', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry'],
            'modules' => ['stock', 'purchasing', 'compliance'],
            'checks' => ['store-opening', 'fire-equipment', 'first-aid'],
            'not_included' => ['Selling at the till (keep your point-of-sale system)', 'Online shop'],
            'first_steps' => [
                ['action' => 'stock.item.created', 'label' => 'Add the items you sell', 'link' => '/stock'],
                ['action' => 'purchasing.order.created', 'label' => 'Order from a supplier', 'link' => '/purchases'],
                ['action' => 'compliance.check.done', 'label' => 'Do the store opening check', 'link' => '/compliance'],
                ['action' => 'work.job.created', 'label' => 'Give someone a store task', 'link' => '/jobs'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Store managers'],
                ['role' => 'staff', 'why' => 'The team on the floor'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['return', 'refund', 'stock', 'order'],
        ],
        'hospitality' => [
            'name' => 'Restaurants and hospitality',
            'industry' => 'Hospitality',
            'description' => 'Bookings, kitchen hygiene checks, stock, functions and maintenance.',
            'words' => ['restaurant', 'restaurants', 'cafe', 'coffee', 'kitchen', 'catering', 'guest house', 'guesthouse', 'lodge', 'hotel', 'b&b', 'bar', 'tavern', 'shisanyama', 'events', 'venue'],
            'wording' => 'hospitality',
            'job_types' => [
                ['name' => 'Maintenance request', 'statuses' => null, 'fields' => [
                    ['key' => 'area', 'label' => 'Room or area', 'type' => 'text', 'required' => true],
                ]],
                ['name' => 'Function or event', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'event_date', 'label' => 'Date of the event', 'type' => 'date', 'required' => true],
                    ['key' => 'guests', 'label' => 'Number of guests', 'type' => 'number', 'required' => true],
                    ['key' => 'quote_amount', 'label' => 'Quote', 'type' => 'money', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry', 'big-quote'],
            'modules' => ['bookings', 'stock', 'compliance'],
            'checks' => ['fridge-temps', 'kitchen-clean', 'fire-equipment', 'first-aid'],
            'not_included' => ['Selling at the till or table (keep your point-of-sale system)', 'Room channel managers (Booking.com, Airbnb)'],
            'first_steps' => [
                ['action' => 'bookings.page.saved', 'label' => 'Open online bookings', 'link' => '/bookings'],
                ['action' => 'compliance.check.done', 'label' => 'Do the first fridge temperature check', 'link' => '/compliance'],
                ['action' => 'compliance.certificate.added', 'label' => 'Add your certificate of acceptability and liquor licence', 'link' => '/compliance'],
                ['action' => 'stock.item.created', 'label' => 'Add the stock you buy in', 'link' => '/stock'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Managers and head chefs'],
                ['role' => 'staff', 'why' => 'Kitchen and front-of-house staff'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['booking', 'table', 'function', 'event', 'menu'],
        ],
        'healthcare' => [
            'name' => 'Healthcare practices',
            'industry' => 'Healthcare',
            'description' => 'Appointments, cold chain and infection control checks, registrations and POPIA.',
            'words' => ['practice', 'clinic', 'doctor', 'gp', 'dentist', 'dental', 'physio', 'physiotherapy', 'optometrist', 'pharmacy', 'medical', 'health', 'patients', 'nurse', 'psychologist'],
            'wording' => 'healthcare',
            'job_types' => [
                ['name' => 'Patient follow-up', 'statuses' => null, 'fields' => [
                    ['key' => 'file_number', 'label' => 'File number', 'type' => 'text', 'required' => false],
                    ['key' => 'patient_phone', 'label' => 'Patient cell number', 'type' => 'phone', 'required' => false],
                ]],
                ['name' => 'Equipment service', 'statuses' => null, 'fields' => [
                    ['key' => 'equipment', 'label' => 'Equipment', 'type' => 'text', 'required' => true],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry'],
            'modules' => ['bookings', 'compliance'],
            'checks' => ['cold-chain', 'infection-control', 'fire-equipment', 'first-aid'],
            'not_included' => ['Clinical notes and medical aid claims (keep your practice management system)'],
            'first_steps' => [
                ['action' => 'bookings.page.saved', 'label' => 'Open online appointments', 'link' => '/bookings'],
                ['action' => 'compliance.check.done', 'label' => 'Do the first medicine fridge check', 'link' => '/compliance'],
                ['action' => 'compliance.certificate.added', 'label' => 'Add each practitioner’s HPCSA registration', 'link' => '/compliance'],
                ['action' => 'compliance.popia.activity_added', 'label' => 'Record how you keep patients’ health information (POPIA)', 'link' => '/compliance'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Practice managers'],
                ['role' => 'staff', 'why' => 'Reception, nurses and practitioners'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['appointment', 'booking', 'prescription', 'results'],
        ],
        'education' => [
            'name' => 'Schools, ECD centres and training',
            'industry' => 'Education',
            'description' => 'Parent queries, maintenance, grounds safety checks and POPIA for children.',
            'words' => ['school', 'schools', 'creche', 'crèche', 'ecd', 'preschool', 'daycare', 'college', 'academy', 'training', 'tutoring', 'learners', 'teachers', 'education'],
            'wording' => 'education',
            'job_types' => [
                ['name' => 'Parent query', 'statuses' => null, 'fields' => [
                    ['key' => 'learner', 'label' => 'Learner', 'type' => 'text', 'required' => false],
                    ['key' => 'grade', 'label' => 'Grade or class', 'type' => 'select', 'required' => false, 'options' => ['ECD', 'Grade R', 'Grade 1–3', 'Grade 4–7', 'Grade 8–9', 'Grade 10–12', 'Adult learners']],
                ]],
                ['name' => 'Maintenance request', 'statuses' => null, 'fields' => [
                    ['key' => 'area', 'label' => 'Classroom or area', 'type' => 'text', 'required' => true],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry'],
            'modules' => ['compliance', 'desk'],
            'checks' => ['school-safety', 'fire-equipment', 'first-aid'],
            'not_included' => ['Marks, reports and timetables (keep your school administration system)', 'Fee billing to parents'],
            'first_steps' => [
                ['action' => 'compliance.check.done', 'label' => 'Do the first grounds safety check', 'link' => '/compliance'],
                ['action' => 'compliance.popia.activity_added', 'label' => 'Record how you keep learners’ information (POPIA)', 'link' => '/compliance'],
                ['action' => 'compliance.certificate.added', 'label' => 'Add teachers’ SACE registrations', 'link' => '/compliance'],
                ['action' => 'work.job.created', 'label' => 'Log a parent query', 'link' => '/jobs'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Principals and heads of department'],
                ['role' => 'staff', 'why' => 'Teachers and support staff'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['parent', 'learner', 'class', 'homework', 'transport'],
        ],
        'manufacturing' => [
            'name' => 'Manufacturing and workshops',
            'industry' => 'Manufacturing',
            'description' => 'Work orders, raw materials, machine maintenance and safety checks.',
            'words' => ['manufacturing', 'factory', 'plant', 'production', 'workshop', 'fabrication', 'engineering', 'machining', 'assembly', 'packaging', 'printing', 'bakery', 'brewery', 'joinery'],
            'wording' => 'manufacturing',
            'job_types' => [
                ['name' => 'Production order', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'product', 'label' => 'Product', 'type' => 'text', 'required' => true],
                    ['key' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'required' => true],
                    ['key' => 'due', 'label' => 'Needed by', 'type' => 'date', 'required' => false],
                ]],
                ['name' => 'Machine breakdown', 'statuses' => null, 'fields' => [
                    ['key' => 'machine', 'label' => 'Machine', 'type' => 'text', 'required' => true],
                ]],
            ],
            'workflows' => ['urgent-job', 'big-quote'],
            'modules' => ['stock', 'purchasing', 'assets', 'compliance'],
            'checks' => ['machine-guards', 'forklift', 'ohs-walk', 'fire-equipment', 'first-aid'],
            'not_included' => ['Bills of materials and production planning (MRP)'],
            'first_steps' => [
                ['action' => 'stock.item.created', 'label' => 'Add your raw materials', 'link' => '/stock'],
                ['action' => 'assets.plan.created', 'label' => 'Set up a machine maintenance plan', 'link' => '/assets'],
                ['action' => 'compliance.check.done', 'label' => 'Do the first machine guard check', 'link' => '/compliance'],
                ['action' => 'work.job.created', 'label' => 'Open a production order', 'link' => '/jobs'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Production managers and foremen'],
                ['role' => 'staff', 'why' => 'Operators and artisans'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['order', 'breakdown', 'machine', 'materials'],
        ],
        // Sprint 45A (ADR-0127): starter templates batch 2.
        'wholesale' => [
            'name' => 'Wholesale and distribution',
            'industry' => 'Wholesale',
            'description' => 'Customer orders, stock in the warehouse, buying, deliveries and warehouse safety.',
            'words' => ['wholesale', 'wholesaler', 'distribution', 'distributor', 'cash and carry', 'supplier to shops', 'warehouse', 'bulk', 'depot', 'importer', 'stockist'],
            'wording' => 'wholesale',
            'job_types' => [
                ['name' => 'Customer order', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'po_number', 'label' => 'Their order number', 'type' => 'text', 'required' => false],
                    ['key' => 'deliver_by', 'label' => 'Deliver by', 'type' => 'date', 'required' => false],
                    ['key' => 'quote_amount', 'label' => 'Order value', 'type' => 'money', 'required' => false],
                ]],
                ['name' => 'Return or credit', 'statuses' => null, 'fields' => [
                    ['key' => 'invoice', 'label' => 'Invoice number', 'type' => 'text', 'required' => true],
                    ['key' => 'reason', 'label' => 'Reason', 'type' => 'select', 'required' => true, 'options' => ['Damaged', 'Wrong item', 'Short delivered', 'Expired', 'Other']],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry', 'big-quote'],
            'modules' => ['stock', 'purchasing', 'delivery', 'compliance'],
            'checks' => ['warehouse-safety', 'forklift', 'fire-equipment', 'first-aid'],
            'not_included' => ['A web shop for customers to order themselves', 'Route optimisation by distance'],
            'first_steps' => [
                ['action' => 'stock.item.created', 'label' => 'Add the products you sell', 'link' => '/stock'],
                ['action' => 'work.job.created', 'label' => 'Take a customer order', 'link' => '/jobs'],
                ['action' => 'delivery.stop.assigned', 'label' => 'Give a delivery to a driver', 'link' => '/dispatch'],
                ['action' => 'purchasing.order.created', 'label' => 'Order stock from a supplier', 'link' => '/purchases'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Sales and warehouse managers'],
                ['role' => 'staff', 'why' => 'Pickers, packers and drivers'],
                ['role' => 'finance', 'why' => 'Debtors and creditors'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['order', 'price list', 'delivery', 'credit note', 'stock'],
        ],
        'security' => [
            'name' => 'Security services',
            'industry' => 'Security',
            'description' => 'Sites, guard patrols, incidents, call-outs and PSIRA registrations.',
            'words' => ['security', 'guarding', 'guards', 'armed response', 'patrol', 'psira', 'cctv', 'alarm', 'access control', 'reaction', 'bodyguard', 'cash in transit'],
            'wording' => 'security',
            'job_types' => [
                ['name' => 'Incident', 'statuses' => null, 'fields' => [
                    ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => true],
                    ['key' => 'kind', 'label' => 'What happened', 'type' => 'select', 'required' => true, 'options' => ['Alarm', 'Break-in or attempt', 'Suspicious person', 'Damage', 'Injury', 'Other']],
                    ['key' => 'case_number', 'label' => 'SAPS case number', 'type' => 'text', 'required' => false],
                ]],
                ['name' => 'Installation or repair', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => true],
                    ['key' => 'system', 'label' => 'System', 'type' => 'select', 'required' => false, 'options' => ['Alarm', 'CCTV', 'Electric fence', 'Access control', 'Gate motor']],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry', 'big-quote'],
            'modules' => ['field', 'compliance'],
            'checks' => ['guard-patrol', 'first-aid', 'fire-equipment'],
            'not_included' => ['Live alarm monitoring from a control room', 'Guard rostering by shift'],
            'first_steps' => [
                ['action' => 'compliance.check.done', 'label' => 'A guard does the first patrol check', 'link' => '/compliance'],
                ['action' => 'compliance.certificate.added', 'label' => 'Add PSIRA registrations', 'link' => '/compliance'],
                ['action' => 'work.job.created', 'label' => 'Log an incident', 'link' => '/jobs'],
                ['action' => 'field.visit.booked', 'label' => 'Book a technician for an install', 'link' => '/visits'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Site supervisors and control room'],
                ['role' => 'staff', 'why' => 'Guards and technicians'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['alarm', 'break-in', 'incident', 'cctv', 'guard'],
        ],
        'facilities' => [
            'name' => 'Facilities management and cleaning',
            'industry' => 'Facilities management',
            'description' => 'Client sites, cleaning rounds, maintenance work orders, equipment and contracts.',
            'words' => ['facilities', 'facility management', 'cleaning', 'cleaners', 'janitorial', 'hygiene services', 'maintenance', 'building maintenance', 'gardening', 'landscaping', 'pest control', 'office parks'],
            'wording' => 'facilities',
            'job_types' => [
                ['name' => 'Work order', 'statuses' => null, 'fields' => [
                    ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => true],
                    ['key' => 'trade', 'label' => 'Trade', 'type' => 'select', 'required' => false, 'options' => ['Cleaning', 'Plumbing', 'Electrical', 'Aircon', 'Garden', 'Pest control', 'General']],
                ]],
                ['name' => 'Client complaint', 'statuses' => null, 'fields' => [
                    ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => true],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry'],
            'modules' => ['field', 'assets', 'contracts', 'compliance'],
            'checks' => ['cleaning-round', 'chemical-store', 'fire-equipment', 'first-aid'],
            'not_included' => ['Building management systems (BMS) and meters'],
            'first_steps' => [
                ['action' => 'contracts.contract.added', 'label' => 'Add a client’s service contract', 'link' => '/contracts'],
                ['action' => 'compliance.check.done', 'label' => 'Do the first cleaning round check', 'link' => '/compliance'],
                ['action' => 'assets.asset.created', 'label' => 'Add the equipment you look after', 'link' => '/assets'],
                ['action' => 'field.visit.booked', 'label' => 'Send someone to a work order', 'link' => '/visits'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Site and contract managers'],
                ['role' => 'staff', 'why' => 'Cleaners and maintenance teams'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['cleaning', 'leak', 'broken', 'aircon', 'complaint'],
        ],
        'agriculture' => [
            'name' => 'Farming and agriculture',
            'industry' => 'Agriculture',
            'description' => 'Farm tasks, inputs in the store, equipment, chemical safety and buyers.',
            'words' => ['farm', 'farming', 'farmer', 'agriculture', 'crops', 'livestock', 'cattle', 'poultry', 'orchard', 'vineyard', 'harvest', 'tractor', 'irrigation', 'nursery', 'agri'],
            'wording' => 'agriculture',
            'job_types' => [
                ['name' => 'Farm task', 'statuses' => null, 'fields' => [
                    ['key' => 'block', 'label' => 'Block, field or camp', 'type' => 'text', 'required' => false],
                    ['key' => 'kind', 'label' => 'Task', 'type' => 'select', 'required' => false, 'options' => ['Planting', 'Spraying', 'Irrigation', 'Harvest', 'Feeding', 'Vet', 'Fencing', 'Repairs']],
                ]],
                ['name' => 'Sale to a buyer', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'produce', 'label' => 'Produce', 'type' => 'text', 'required' => true],
                    ['key' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'required' => false],
                    ['key' => 'quote_amount', 'label' => 'Price', 'type' => 'money', 'required' => false],
                ]],
            ],
            'workflows' => ['urgent-job', 'big-quote'],
            'modules' => ['stock', 'assets', 'compliance'],
            'checks' => ['chemical-store', 'forklift', 'first-aid', 'fire-equipment'],
            'not_included' => ['Crop and herd records by animal or hectare', 'Weather and soil sensors'],
            'first_steps' => [
                ['action' => 'stock.item.created', 'label' => 'Add your inputs (seed, feed, fertiliser)', 'link' => '/stock'],
                ['action' => 'assets.asset.created', 'label' => 'Add tractors and equipment', 'link' => '/assets'],
                ['action' => 'compliance.check.done', 'label' => 'Check the chemical store', 'link' => '/compliance'],
                ['action' => 'work.job.created', 'label' => 'Give the team a farm task', 'link' => '/jobs'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Farm managers and foremen'],
                ['role' => 'staff', 'why' => 'Farm workers'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['order', 'produce', 'delivery', 'price'],
        ],
        'solar' => [
            'name' => 'Solar and electrical installers',
            'industry' => 'Solar and electrical',
            'description' => 'Site visits, quotes, installs with safety checks, CoCs and maintenance.',
            'words' => ['solar', 'pv', 'inverter', 'inverters', 'batteries', 'backup power', 'load shedding', 'electrician', 'electrical contractor', 'coc', 'installer', 'panels', 'off-grid'],
            'wording' => 'solar',
            'job_types' => [
                ['name' => 'Solar install', 'statuses' => 'quoted', 'fields' => [
                    ['key' => 'system_size', 'label' => 'System size (kW)', 'type' => 'number', 'required' => false],
                    ['key' => 'battery', 'label' => 'Battery (kWh)', 'type' => 'number', 'required' => false],
                    ['key' => 'quote_amount', 'label' => 'Quote', 'type' => 'money', 'required' => false],
                    ['key' => 'coc', 'label' => 'CoC number', 'type' => 'text', 'required' => false],
                ]],
                ['name' => 'Service or fault', 'statuses' => null, 'fields' => [
                    ['key' => 'fault', 'label' => 'What’s wrong', 'type' => 'select', 'required' => false, 'options' => ['No power', 'Inverter error', 'Battery not charging', 'Panels low output', 'Annual service']],
                ]],
            ],
            'workflows' => ['urgent-job', 'whatsapp-enquiry', 'big-quote'],
            'modules' => ['field', 'stock', 'assets', 'compliance'],
            'checks' => ['heights-and-electrical', 'first-aid', 'fire-equipment'],
            'not_included' => ['System sizing and yield design (use your design tool)', 'Monitoring inverters remotely'],
            'first_steps' => [
                ['action' => 'billing.quote.created', 'label' => 'Send a quote for an install', 'link' => '/quotes'],
                ['action' => 'field.visit.booked', 'label' => 'Book the install team', 'link' => '/visits'],
                ['action' => 'compliance.check.done', 'label' => 'Do the heights and electrical check on site', 'link' => '/compliance'],
                ['action' => 'compliance.certificate.added', 'label' => 'Add your wireman’s licence or PV GreenCard', 'link' => '/compliance'],
            ],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'Project managers'],
                ['role' => 'staff', 'why' => 'Installers and electricians'],
                ['role' => 'finance', 'why' => 'Quotes and deposits'],
            ],
            'dashboard' => 'company',
            'routing_words' => ['solar', 'inverter', 'battery', 'quote', 'no power'],
        ],
        'general' => [
            'name' => 'General business',
            'industry' => 'Any',
            'description' => 'A simple start for any business: jobs, approvals and an inbox.',
            'words' => [],
            'wording' => null,
            'job_types' => [],
            'workflows' => ['urgent-job'],
            'roles' => [
                ['role' => 'supervisor', 'why' => 'People who lead a team'],
                ['role' => 'staff', 'why' => 'Everyone who does the work'],
            ],
            'dashboard' => 'company',
            'routing_words' => [],
        ],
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
        // Sprint 57G (ADR-0164): one sender's emails to one address in an hour. Past the first
        // limit they go to Possible spam; past the second they aren't kept at all.
        'per_sender_hourly' => 20,
        'per_sender_hourly_drop' => 60,
        // Sprint 57H: Possible spam nobody brought back is deleted after this many days.
        'spam_keep_days' => (int) env('UWH_INBOX_SPAM_KEEP_DAYS', 30),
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
            'app_id' => env('UWH_WHATSAPP_APP_ID'),
            'app_secret' => env('UWH_WHATSAPP_APP_SECRET'),
            'verify_token' => env('UWH_WHATSAPP_VERIFY_TOKEN'),
            'window_hours' => 24,
            // Template used to reach someone with buttons outside the 24-hour window
            // (e.g. approvals). Each group creates it in WhatsApp Manager with two quick-reply buttons.
            'action_template' => env('UWH_WHATSAPP_ACTION_TEMPLATE', 'uwh_approval_request'),
            'action_template_language' => env('UWH_WHATSAPP_ACTION_TEMPLATE_LANGUAGE', 'en'),
            // Sprint 21D: deal follow-ups ({{1}} = deal, {{2}} = stage), with "Done" and "Tomorrow" quick replies.
            'follow_up_template' => env('UWH_WHATSAPP_FOLLOW_UP_TEMPLATE', 'uwh_sales_follow_up'),
        ],
    ],

    // AI drafts (ADR-0011, ADR-0030): people always check before anything takes effect.
    'ai' => [
        'anthropic_key' => env('UWH_ANTHROPIC_API_KEY'),
        'anthropic_url' => env('UWH_ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
        'model' => env('UWH_AI_MODEL', 'claude-sonnet-5-5'),
        // OpenAI-compatible speech-to-text (OpenAI or a self-hosted Whisper server).
        'transcribe_url' => env('UWH_TRANSCRIBE_URL'),
        'transcribe_key' => env('UWH_TRANSCRIBE_API_KEY'),
        'transcribe_model' => env('UWH_TRANSCRIBE_MODEL', 'whisper-1'),
        'max_audio_bytes' => 10 * 1024 * 1024,
        // Sprint 54B (ADR-0152): daily caps on AI requests.
        'daily_per_workspace' => (int) env('UWH_AI_DAILY_PER_WORKSPACE', 1000),
        'daily_public' => (int) env('UWH_AI_DAILY_PUBLIC', 3000),
        // R2 (ADR-0168): AI credits. One credit is one request to the AI (a question to My Buddy, a drafted workflow).
        // Each package includes some per person a month (HQ sets it per package); when they run out, packs are bought.
        'credits_per_person_default' => (int) env('UWH_AI_CREDITS_PER_PERSON', 50),
        'credits_without_package' => (int) env('UWH_AI_CREDITS_WITHOUT_PACKAGE', 100),
        // Credits => price before VAT, in cents.
        'packs' => [500 => 9900, 2000 => 34900, 5000 => 79900],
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

    // Quotes and invoices (ADR-0046). VAT in basis points: 1500 = 15%.
    'purchasing' => [
        // Photos on purchase requests and deliveries: private, opened through signed links.
        'disk' => env('UWH_PURCHASING_DISK', env('UWH_ATTACHMENTS_DISK', 'local')),
    ],

    'billing' => [
        'vat_rate_bp' => 1500,
        // Document dates are South African dates.
        'timezone' => 'Africa/Johannesburg',
        // The Meta-approved WhatsApp template for quotes sent outside the 24-hour window,
        // with Accept quote / Call me quick replies (parameters: name, number, company, total, link).
        'whatsapp_quote_template' => env('UWH_WHATSAPP_QUOTE_TEMPLATE', 'uwh_quote'),
        // Invoices and payment reminders on WhatsApp (Sprint 22D), Meta-approved templates.
        'whatsapp_invoice_template' => env('UWH_WHATSAPP_INVOICE_TEMPLATE', 'uwh_invoice'),
        'whatsapp_reminder_template' => env('UWH_WHATSAPP_REMINDER_TEMPLATE', 'uwh_payment_reminder'),
    ],

    // Calendar (ADR-0025). Uses the same Microsoft and Google apps as the inbox.
    // Sprint 45D (ADR-0130): SARS e-invoicing isn't mandatory and its rules aren't final. HQ updates this when SARS publishes them.
    'einvoicing' => [
        'sars_status' => env('UWH_SARS_EINVOICING_STATUS', 'not-final'), // not-final, final, live
        'sars_summary' => env('UWH_SARS_EINVOICING_SUMMARY', 'Not required yet. SARS has confirmed e-invoicing through accredited providers on the Peppol network, but its regulations and technical rules are still being finalised after the 2026 consultation. Large businesses are expected first, from about 2028. Invoices that are ready now will need no changes later.'),
        'sars_checked_on' => env('UWH_SARS_EINVOICING_CHECKED', '2026-12-25'),
        'sars_link' => env('UWH_SARS_EINVOICING_LINK', 'https://www.sars.gov.za/'),
    ],

    // Sprint 45C: OneDrive and Google Drive use the same Microsoft and Google apps as the inbox.
    'drives' => [
        'oauth_redirect' => env('UWH_DRIVES_OAUTH_REDIRECT', 'https://app.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost').'/api/v1/drives/oauth/relay'),
    ],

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

    // Self sign-up with a free trial (Sprint 29B, ADR-0075). Switched in the HQ console and
    // sent to every cell with the platform keys; off until HQ turns it on.
    // Paying for packages (Sprint 29C, ADR-0076). Keys and mode are set in HQ → Platform keys.
    'subscriptions' => [
        'paystack_webhook' => 'https://'.env('UWH_HQ_HOST', 'hq.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost')).'/api/v1/hq/webhooks/paystack',
        'stripe_webhook' => 'https://'.env('UWH_HQ_HOST', 'hq.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost')).'/api/v1/hq/webhooks/stripe',
        // Days after a failed charge to try again; then the package moves after the grace days.
        'retry_days' => [1, 3, 5],
        'grace_days' => 14,
    ],

    // SARS tax tables loaded in HQ (JSON keyed by the year the tax year ends), over the ones in the code.
    'payroll' => [
        'tax_tables' => env('UWH_PAYROLL_TAX_TABLES', ''),
        // Batch C (ADR-0171): "your payslip is ready" goes out this long after a run is locked, so a mistake can be undone first.
        'payslip_delay_minutes' => (int) env('UWH_PAYROLL_PAYSLIP_DELAY_MINUTES', 10),
    ],

    // WhatsApp credit (Sprint 29D, ADR-0077): rand per delivered message before VAT, set in HQ.
    'credits' => [
        'prices' => [
            'za' => ['marketing' => '0.85', 'utility' => '0.22', 'authentication' => '0.22', 'service' => '0.22'],
            'other' => ['marketing' => '1.30', 'utility' => '0.35', 'authentication' => '0.35', 'service' => '0.35'],
        ],
        // Meta's free service replies a month for each business number.
        'free_service_per_number' => 1000,
        'min_topup_minor' => 10000,
    ],

    // Sprint 31B: the public status page. A disk on separate storage (another provider or region)
    // gets status.json and index.html each minute, so the page stays up when we're down.
    'status' => [
        'disk' => env('UWH_STATUS_DISK', ''),
    ],

    // What's new, published in HQ and sent to cells with the keys (Sprint 30C): JSON.
    'changelog' => '[]',

    // The public website (Sprint 30A): prices come from HQ with the platform keys.
    // Sprint 31D (ADR-0085): "download my data" copies, and our Information Officer (set in HQ).
    'privacy' => [
        'disk' => env('UWH_PRIVACY_DISK', 'local'),
        'officer_name' => '',
        'officer_email' => '',
        'deputy_name' => '',
        'registration' => '',
        'address' => '',
    ],

    'website' => [
        'packages' => '[]',
        // Sprint 30E: what the website bot may say, written in HQ (JSON list of {id, question, answer}).
        'answers' => '[]',
        // Sprint 31B: the status page snapshot from HQ (JSON).
        'status' => '{}',
        'whatsapp_sales' => env('UWH_WHATSAPP_SALES', ''),
        'whatsapp_support' => env('UWH_WHATSAPP_SUPPORT', ''),
        'support_hours' => 'Weekdays 8:00 to 17:00',
    ],

    'sign_up' => [
        // Sprint 52 (ADR-0145): "open", or "waitlist" while sign-ups are closed. Set from HQ → Launch.
        'mode' => env('UWH_SIGN_UP_MODE', 'open'),
        'trial' => env('UWH_SIGN_UP_TRIAL', 'off'),
        'trial_days' => env('UWH_SIGN_UP_TRIAL_DAYS', '14'),
    ],

    'identity' => [
        'invitation_days' => 7,
        'mobile_access_minutes' => 15, // keep in step with sanctum.expiration
        'mobile_refresh_days' => 30,
        'handoff_seconds' => 120,
        'password_min_length' => 12,
        // Test servers only: a fixed two-step code instead of an authenticator app. Ignored in production.
        'test_two_factor_code' => (string) env('UWH_TEST_TWO_FACTOR_CODE', ''),
        // Sprint 54A (ADR-0150): owners, admins, finance and HR must use two-step; 7 days to set it up from this date or joining.
        'privileged_two_factor_from' => env('UWH_PRIVILEGED_2FA_FROM', '2026-12-27'),
        // "Confirm it's you" before risky actions (Sprint 54A-2). Only the test suite turns it off; its own tests turn it on.
        'recent_auth' => (bool) env('UWH_RECENT_AUTH', true),
        // Sign in with Google or Microsoft (ADR-0039). Uses the same Microsoft and Google
        // apps as the inbox; this one fixed address on the shared app host must also be
        // registered with both, and hands the browser back to the workspace that started.
        'social_redirect' => env('UWH_SIGN_IN_OAUTH_REDIRECT', 'https://app.'.env('UWH_PLATFORM_DOMAIN', 'uwh.localhost').'/api/v1/auth/social/relay'),
        // Where the phone app is sent back to after signing in with Google or Microsoft.
        'phone_scheme' => 'unifiedworkhub',
        // Invite links can't let people in automatically for these domains: anyone can get an address there.
        'public_email_domains' => [
            'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'yahoo.com', 'ymail.com',
            'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'zoho.com',
            'yandex.com', 'webmail.co.za', 'mweb.co.za', 'telkomsa.net', 'vodamail.co.za', 'iafrica.com', 'lantic.net', 'afrihost.co.za',
        ],
    ],
];

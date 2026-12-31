<?php

return [
    'nodeveyr_egg_path' => env('NODEAEVOR_NODEVEYR_EGG_PATH', '/etc/nodeaevor/nodeveyr-egg.json'),
    // Opt-in cutover: existing sessions require fresh login when enabled.
    'stage18' => ['game_toolkits'=>env('NODEAEVOR_GAME_TOOLKITS',false),'game_profiles'=>[],'mcp'=>env('NODEAEVOR_MCP',false),'mcp_power'=>env('NODEAEVOR_MCP_POWER',false)],
    'stage06' => ['console_snapshots'=>env('NODEAEVOR_CONSOLE_SNAPSHOTS',false)],
    'stage07' => ['file_history'=>env('NODEAEVOR_FILE_HISTORY',false)],
    'roles' => ['inspection_enabled' => env('NODEAEVOR_STAFF_INSPECTION', false), 'customer_groups' => env('NODEAEVOR_CUSTOMER_GROUPS', false), 'scoped_power'=>env('NODEAEVOR_SCOPED_POWER',false)],
    'account' => [
        'external_identities' => env('NODEAEVOR_EXTERNAL_IDENTITIES', false),
        'passkeys' => env('NODEAEVOR_PASSKEYS', false),
        'password_minimum' => env('NODEAEVOR_PASSWORD_MINIMUM', 8),
        'trusted_devices' => env('NODEAEVOR_TRUSTED_DEVICES', false),
        'staff_mfa' => env('NODEAEVOR_STAFF_MFA', false),
        'auth_requests_per_minute' => env('NODEAEVOR_AUTH_REQUESTS_PER_MINUTE', 10),
        'reset_requests_per_minute' => env('NODEAEVOR_RESET_REQUESTS_PER_MINUTE', 2),
        'login_attempts' => env('NODEAEVOR_LOGIN_ATTEMPTS', 3),
        'lockout_minutes' => env('NODEAEVOR_LOCKOUT_MINUTES', 2),
    ],
    // Secrets must be ciphertext produced by the local identity-secret operator command.
    'identities' => [
        'discord' => ['enabled'=>env('NODEAEVOR_DISCORD_ENABLED',false),'client_id'=>env('NODEAEVOR_DISCORD_CLIENT_ID'),'secret_encrypted'=>env('NODEAEVOR_DISCORD_SECRET_ENCRYPTED')],
        'google' => ['enabled'=>env('NODEAEVOR_GOOGLE_ENABLED',false),'client_id'=>env('NODEAEVOR_GOOGLE_CLIENT_ID'),'secret_encrypted'=>env('NODEAEVOR_GOOGLE_SECRET_ENCRYPTED')],
        'oidc' => ['enabled'=>env('NODEAEVOR_OIDC_ENABLED',false),'client_id'=>env('NODEAEVOR_OIDC_CLIENT_ID'),'secret_encrypted'=>env('NODEAEVOR_OIDC_SECRET_ENCRYPTED'),
            'issuer'=>env('NODEAEVOR_OIDC_ISSUER'),'authorize'=>env('NODEAEVOR_OIDC_AUTHORIZE'),'token'=>env('NODEAEVOR_OIDC_TOKEN'),'jwks'=>env('NODEAEVOR_OIDC_JWKS'),'basic_auth'=>env('NODEAEVOR_OIDC_BASIC_AUTH',true)],
    ],
    // Enable only after deploying the correlated restore callback to every participating Wings node.
    'stage08' => ['resource_events' => env('NODEAEVOR_RESOURCE_EVENTS', false), 'auto_preflight_backup' => env('NODEAEVOR_AUTO_PREFLIGHT_BACKUP', false), 'database_admin_links' => [], 'workflow_actions' => [], 'workflow_cross_server_grants' => [], 'reinstall_backup_required' => env('NODEAEVOR_REINSTALL_BACKUP_REQUIRED', false), 'image_change_backup_required' => env('NODEAEVOR_IMAGE_CHANGE_BACKUP_REQUIRED', false), 'correlated_restore' => env('NODEAEVOR_CORRELATED_RESTORE', false), 'database_health' => env('NODEAEVOR_DATABASE_HEALTH', false), 'database_health_tls_ca' => env('NODEAEVOR_DATABASE_HEALTH_TLS_CA'), 'schedule_history' => env('NODEAEVOR_SCHEDULE_HISTORY', false), 'workflow_runtime' => env('NODEAEVOR_WORKFLOW_RUNTIME', false), 'database_transfer' => env('NODEAEVOR_DATABASE_TRANSFER', false)],
    // Operator-reviewed egg registry; populate in deployment config and rebuild config cache.
    'stage17' => ['automatic'=>env('NODEAEVOR_MINECRAFT_AUTOMATIC',false),'automatic_policies'=>[],'properties'=>env('NODEAEVOR_MINECRAFT_PROPERTIES',false),'runtime_switch'=>env('NODEAEVOR_MINECRAFT_RUNTIME_SWITCH',false),'runtime_startups'=>[], 'live'=>env('NODEAEVOR_MINECRAFT_LIVE',false),'prepare'=>env('NODEAEVOR_MINECRAFT_PREPARE',false),'player_status'=>env('NODEAEVOR_MINECRAFT_STATUS',false),'player_commands'=>env('NODEAEVOR_MINECRAFT_PLAYER_COMMANDS',false),'offline_export'=>env('NODEAEVOR_MINECRAFT_OFFLINE_EXPORT',false),'offline_key'=>env('NODEAEVOR_MINECRAFT_OFFLINE_KEY')],
    'stage16' => ['enabled'=>env('NODEAEVOR_MINECRAFT_PLANS',false),'user_agent'=>env('NODEAEVOR_MINECRAFT_USER_AGENT'),'curseforge_key'=>env('NODEAEVOR_CURSEFORGE_API_KEY'),'eggs'=>[]],
    'stage15' => ['enabled'=>env('NODEAEVOR_PUBLIC_STATUS',false),'embed'=>env('NODEAEVOR_STATUS_EMBED',false),'shell_link'=>env('NODEAEVOR_STATUS_SHELL_LINK',false),'email'=>env('NODEAEVOR_STATUS_EMAIL',false),'public_url'=>env('NODEAEVOR_STATUS_PUBLIC_URL')],
    'stage14' => ['enabled'=>env('NODEAEVOR_INCIDENTS',false),'heartbeat_token'=>env('NODEAEVOR_INCIDENT_HEARTBEAT_TOKEN'),'heartbeat_stale'=>env('NODEAEVOR_INCIDENT_HEARTBEAT_STALE',300)],
    'stage13' => ['enabled'=>env('NODEAEVOR_COMMUNICATIONS',false)],
    'stage11' => ['shared_queue'=>env('NODEAEVOR_MONITORING_SHARED_QUEUE',false),'threshold_cpu'=>env('NODEAEVOR_MONITORING_CPU_THRESHOLD',90),'threshold_memory'=>env('NODEAEVOR_MONITORING_MEMORY_THRESHOLD',90),'threshold_filesystem'=>env('NODEAEVOR_MONITORING_FILESYSTEM_THRESHOLD',90),'exporter_hash'=>env('NODEAEVOR_MONITORING_EXPORTER_SHA256'),'exporter_nodes'=>env('NODEAEVOR_MONITORING_EXPORTER_NODES'),'enabled'=>env('NODEAEVOR_MONITORING',false),'batch'=>env('NODEAEVOR_MONITORING_BATCH',10),'raw_days'=>env('NODEAEVOR_MONITORING_RAW_DAYS',7),'rollup_days'=>env('NODEAEVOR_MONITORING_ROLLUP_DAYS',90),'failure_threshold'=>env('NODEAEVOR_MONITORING_FAILURES',3),'slow_ms'=>env('NODEAEVOR_MONITORING_SLOW_MS',1000),'stale_seconds'=>env('NODEAEVOR_MONITORING_STALE_SECONDS',300)],
    'stage10' => ['dns'=>env('NODEAEVOR_DNS',false),'dns_zone'=>env('NODEAEVOR_CF_ZONE'),'dns_domain'=>env('NODEAEVOR_CF_DOMAIN'),'dns_token'=>env('NODEAEVOR_CF_TOKEN'),'groups'=>env('NODEAEVOR_SERVER_GROUPS',false),'offline_migration'=>env('NODEAEVOR_OFFLINE_MIGRATION',false),'enrollment'=>env('NODEAEVOR_NODE_ENROLLMENT',false),'fleet_execution'=>env('NODEAEVOR_FLEET_EXECUTION',false),'topology'=>env('NODEAEVOR_TOPOLOGY',false),'transfer_history'=>env('NODEAEVOR_TRANSFER_HISTORY',false),'correlated_transfer'=>env('NODEAEVOR_CORRELATED_TRANSFER',false)],
    'stage09' => ['egg_approval' => env('NODEAEVOR_EGG_APPROVAL', false), 'admin_operations' => env('NODEAEVOR_ADMIN_OPERATIONS', false), 'correlated_install' => env('NODEAEVOR_CORRELATED_INSTALL', false), 'self_service' => env('NODEAEVOR_SELF_SERVICE', false), 'self_service_offers' => [], 'catalog_public_key' => env('NODEAEVOR_MODULE_CATALOG_PUBLIC_KEY', ''), 'lifecycle_history' => env('NODEAEVOR_INSTALL_HISTORY', false), 'egg_review_history' => env('NODEAEVOR_EGG_REVIEW_HISTORY', false), 'settings_audit' => env('NODEAEVOR_SETTINGS_AUDIT', false), 'database_host_health' => env('NODEAEVOR_DATABASE_HOST_HEALTH', false), 'database_host_probes' => [],'templates_enabled' => env('NODEAEVOR_TEMPLATES', false), 'quota_enabled' => env('NODEAEVOR_USER_QUOTAS', false), 'default_quota' => [], 'user_quotas' => [],'staff_overview' => env('NODEAEVOR_STAFF_OVERVIEW', false),'preserve_uncertain_provisioning' => env('NODEAEVOR_PRESERVE_UNCERTAIN_PROVISIONING', false), 'branding_studio' => env('NODEAEVOR_BRANDING_STUDIO', false), 'module_manager' => env('NODEAEVOR_MODULE_MANAGER', false), 'module_safe_mode' => env('NODEAEVOR_MODULE_SAFE_MODE', false)],
    'sessions' => ['enabled' => env('NODEAEVOR_TRACKED_SESSIONS', false)],
    // Published deployment configuration, separate from drafts. Stage 9 owns the authorized editing UI.
    // Rebuild Laravel's config cache after changing these values. No existing app settings are overwritten.
    'brand' => [
        'published' => [
            'version' => 1,
            'name' => env('NODEAEVOR_BRAND_NAME'),
            'title' => env('NODEAEVOR_BRAND_TITLE'),
            'logo_dark' => env('NODEAEVOR_BRAND_LOGO_DARK'),
            'logo_light' => env('NODEAEVOR_BRAND_LOGO_LIGHT'),
            'favicon' => env('NODEAEVOR_BRAND_FAVICON'),
            'app_icon' => env('NODEAEVOR_BRAND_APP_ICON'),
            'accent' => env('NODEAEVOR_BRAND_ACCENT'),
            'canvas' => env('NODEAEVOR_BRAND_CANVAS'),
            'login_message' => env('NODEAEVOR_BRAND_LOGIN_MESSAGE'),
            'company' => env('NODEAEVOR_BRAND_COMPANY'),
            'footer' => env('NODEAEVOR_BRAND_FOOTER'),
            'support_url' => env('NODEAEVOR_BRAND_SUPPORT_URL'),
            'legal_url' => env('NODEAEVOR_BRAND_LEGAL_URL'),
            'email_name' => env('NODEAEVOR_BRAND_EMAIL_NAME'),
        ],
    ],
];

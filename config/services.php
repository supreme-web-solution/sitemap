<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'zernio' => [
        'base_url' => env('ZERNIO_BASE_URL', 'https://zernio.com/api/v1'),
        'api_key' => env('ZERNIO_API_KEY'),
    ],

    /*
    | Unipile — connects a customer's own WhatsApp (scan a QR code) so they can message leads from it.
    | Add the webhook https://YOUR-APP-HOST/webhooks/unipile in the Unipile dashboard (message.new,
    | account.status.disconnected, account.remove).
    */
    'unipile' => [
        'base_url' => env('UNIPILE_BASE_URL', 'https://api.unipile.com/v2'),
        'api_key' => env('UNIPILE_API_KEY'),
        'webhook_secret' => env('UNIPILE_WEBHOOK_SECRET'),
    ],

    'mindcase' => [
        'key' => env('MINDCASE_API_KEY'),
        'base_url' => env('MINDCASE_BASE_URL', 'https://api.mindcase.co/v1'),
    ],

    /*
    | Anthropic — site planning, AI edits, follow-up sequence drafts, locale translation.
    | OpenAI — Command Center AI employee (config/command_center.php).
    | Zernio — SMS/WhatsApp; Command Center WhatsApp uses ZERNIO_WHATSAPP_* and ZERNIO_WEBHOOK_*.
    | OpenAI / OpenRouter — editor hero photo generation (see config/sites.php).
    */

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),
        // Site editor chat: turn routing, edit planner, section CSS, design critic.
        'fast_model' => env('ANTHROPIC_MODEL_FAST', 'claude-haiku-4-5'),
        // Site editor chat: the agent that reads the website and makes the changes itself.
        'editor_model' => env('ANTHROPIC_MODEL_EDITOR', 'claude-sonnet-5-5'),
        // How hard that model thinks: low, medium, high, xhigh or max. Higher costs more and takes longer.
        'editor_effort' => env('ANTHROPIC_EDITOR_EFFORT', 'medium'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'url' => env('OPENROUTER_URL', 'https://openrouter.ai/api/v1'),
        'referer' => env('OPENROUTER_HTTP_REFERER', env('APP_URL')),
        'title' => env('OPENROUTER_APP_TITLE', env('APP_NAME')),
    ],

    /*
    | Site logos, gallery photos, AI images, and service cards. When configured,
    | uploads go to Cloudinary (stored as WebP) and are delivered with f_auto,q_auto.
    | CLOUDINARY_URL alone is enough; the split vars are also supported.
    */
    'cloudinary' => [
        'url' => env('CLOUDINARY_URL'),
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'key' => env('CLOUDINARY_API_KEY'),
        'secret' => env('CLOUDINARY_API_SECRET'),
        'folder' => env('CLOUDINARY_FOLDER', 'mapmatic'),
        'secure' => (bool) env('CLOUDINARY_SECURE', true),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Free mid-market rates (no API key). Used to charge Paystack / Flutterwave
    | in NGN when invoices are stored in USD. Cache for several hours — the
    | open endpoint only refreshes about once per day.
    */
    'exchange_rate' => [
        'url' => env('EXCHANGE_RATE_URL', 'https://open.er-api.com/v6/latest'),
    ],

    /*
    | Team plan billing (platform Stripe — not client invoice gateways).
    | When set with a plan.stripe_price_id, owners can self-serve upgrade via Checkout.
    */
    'billing' => [
        'stripe_secret' => env('STRIPE_SECRET'),
        'stripe_webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    /*
    | D-ID — AI presenter sales video for each website (studio.d-id.com → Account → API key).
    | Paste the key exactly as D-ID shows it. Leave blank to hide video generation.
    */
    'did' => [
        'api_key' => env('DID_API_KEY'),
        'base_url' => env('DID_BASE_URL', 'https://api.d-id.com'),
    ],

    /*
    | Simli — live lip-synced talking avatars for the website assistant.
    | Create a key at app.simli.com. Leave blank to keep still-photo mode only.
    */
    'simli' => [
        'api_key' => env('SIMLI_API_KEY'),
        'base_url' => env('SIMLI_BASE_URL', 'https://api.simli.ai'),
    ],

    /*
    | Cloudflare for SaaS — automatic HTTPS for customer and branded preview domains.
    | Create an API token with Zone → SSL and Certificates → Edit on the mapmaticapp.com zone.
    | Leave blank in local/dev; domain verification still works without it.
    */
    'cloudflare' => [
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
        'zone_id' => env('CLOUDFLARE_ZONE_ID'),
        // Fallback Origin is configured in the Cloudflare dashboard (origin.mapmaticapp.com).
        // Per-hostname custom_origin_server / custom_origin_sni requires paid SSL for SaaS
        // provisioning — leave custom_origin false on Free (error 1456 otherwise).
        'origin_hostname' => env('CLOUDFLARE_ORIGIN_HOSTNAME'),
        'custom_origin' => (bool) env('CLOUDFLARE_CUSTOM_ORIGIN', false),
    ],

];

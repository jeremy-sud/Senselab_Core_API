<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Google Gemini API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuración para la integración con Google Gemini AI
    | API GRATUITA - Sin costos de uso
    |
    | Obtener API Key: https://aistudio.google.com/
    |
    */

    // API Key de Google Gemini (obtener gratis en aistudio.google.com)
    'api_key' => env('GEMINI_API_KEY', ''),

    // URL base de la API
    'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),

    // Gobernanza y privacidad (SEC-09):
    // Prohibido usar Gemini Free Tier en producción salvo endpoint corporativo zero-retention.
    'enterprise_zero_retention' => (bool) env('GEMINI_ENTERPRISE_ZERO_RETENTION', false),
    'monthly_token_quota' => (int) env('AI_MONTHLY_TOKEN_QUOTA', 500000),
    'pii_redaction_enabled' => (bool) env('AI_PII_REDACTION_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Modelos Disponibles (Gratuitos)
    |--------------------------------------------------------------------------
    */
    'models' => [
        // Modelo principal para chat - Rápido, gratuito y con mayor cuota
        'chat' => env('GEMINI_CHAT_MODEL', 'gemini-2.5-flash'),

        // Modelo con capacidad de visión para OCR (multimodal)
        'vision' => env('GEMINI_VISION_MODEL', 'gemini-2.5-flash'),

        // Modelo para tareas complejas
        'pro' => env('GEMINI_PRO_MODEL', 'gemini-2.5-pro'),

        // Modelo de embeddings semánticos (FASE 71.1)
        'embedding' => env('GEMINI_EMBEDDING_MODEL', 'text-embedding-004'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tarifas FinOps por 1M tokens en USD (FASE 71.2 — ai_usage_logs)
    |--------------------------------------------------------------------------
    */
    'pricing' => [
        'gemini-2.5-flash' => ['input_per_million_usd' => '0.15', 'output_per_million_usd' => '0.60'],
        'gemini-2.5-pro' => ['input_per_million_usd' => '1.25', 'output_per_million_usd' => '10.00'],
        'gemini-2.0-flash' => ['input_per_million_usd' => '0.10', 'output_per_million_usd' => '0.40'],
        'text-embedding-004' => ['input_per_million_usd' => '0.025', 'output_per_million_usd' => '0.00'],
        'gpt-4o-mini' => ['input_per_million_usd' => '0.15', 'output_per_million_usd' => '0.60'],
        'default' => ['input_per_million_usd' => '0.15', 'output_per_million_usd' => '0.60'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Caché Semántico por Hash SHA-256 (FASE 71.2 — OCR y CABYS)
    |--------------------------------------------------------------------------
    */
    'semantic_cache' => [
        'enabled' => (bool) env('AI_SEMANTIC_CACHE_ENABLED', true),
        'ttl_seconds' => max(60, (int) env('AI_SEMANTIC_CACHE_TTL_SECONDS', 86400)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limits (Tier Gratuito)
    |--------------------------------------------------------------------------
    | Gemini Free Tier (actualizado mayo 2026):
    | - gemini-2.5-flash: 10 RPM, 500 RPD  ← MODELO ACTIVO EN PRODUCCIÓN
    | - gemini-2.0-flash: 15 RPM, 1500 RPD (cuota agotada, reemplazado)
    | - gemini-2.5-pro:    5 RPM,  100 RPD (reservado para tareas complejas)
    |
    | Nota: cada modelo tiene su propia cuota independiente.
    | Referencia: https://ai.google.dev/pricing
    |
    */
    'rate_limits' => [
        'gemini-2.5-flash' => [
            'rpm' => 10,           // Requests per minute (Free Tier)
            'tpm' => 250000,       // Tokens per minute
            'rpd' => 500,          // Requests per day (Free Tier)
        ],
        'gemini-2.0-flash' => [
            'rpm' => 15,           // Requests per minute
            'tpm' => 1000000,      // Tokens per minute
            'rpd' => 1500,         // Requests per day
        ],
        'gemini-2.5-pro' => [
            'rpm' => 5,
            'tpm' => 250000,
            'rpd' => 100,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Generación
    |--------------------------------------------------------------------------
    */
    'generation' => [
        'temperature' => 0.7,
        'top_p' => 0.95,
        'top_k' => 40,
        'max_output_tokens' => 2048,
    ],

    /*
    |--------------------------------------------------------------------------
    | Safety Settings
    |--------------------------------------------------------------------------
    | Configuración de seguridad para filtrar contenido
    */
    'safety_settings' => [
        [
            'category' => 'HARM_CATEGORY_HARASSMENT',
            'threshold' => 'BLOCK_ONLY_HIGH',
        ],
        [
            'category' => 'HARM_CATEGORY_HATE_SPEECH',
            'threshold' => 'BLOCK_ONLY_HIGH',
        ],
        [
            'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
            'threshold' => 'BLOCK_ONLY_HIGH',
        ],
        [
            'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
            'threshold' => 'BLOCK_ONLY_HIGH',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración OCR
    |--------------------------------------------------------------------------
    */
    'ocr' => [
        'max_file_size' => 10 * 1024 * 1024, // 10MB
        'supported_formats' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        'model' => env('GEMINI_VISION_MODEL', 'gemini-2.5-flash'), // Modelo multimodal con visión
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración Chatbot
    |--------------------------------------------------------------------------
    */
    'chatbot' => [
        'model' => 'gemini-2.5-flash',
        'context_messages' => 5,
        'max_tokens' => 2048,
        'temperature' => 0.7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => true,
        'ttl' => 3600, // 1 hora
        'prefix' => 'gemini_',
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => env('GEMINI_LOG_ENABLED', true),
        'channel' => env('GEMINI_LOG_CHANNEL', 'daily'),
    ],
];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default AI Provider Names
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the AI providers below should be the
    | default for AI operations when no explicit provider is provided
    | for the operation. This should be any provider defined below.
    |
    */

    'default' => 'openai',
    'default_for_images' => 'gemini',
    'default_for_audio' => 'openai',
    'default_for_transcription' => 'openai',
    'default_for_embeddings' => 'openai',
    'default_for_reranking' => 'cohere',

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Below you may configure caching strategies for AI related operations
    | such as embedding generation. You are free to adjust these values
    | based on your application's available caching stores and needs.
    |
    */

    'caching' => [
        'embeddings' => [
            'cache' => false,
            'store' => env('CACHE_STORE', 'database'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Providers
    |--------------------------------------------------------------------------
    |
    | Below are each of your AI providers defined for this application. Each
    | represents an AI provider and API key combination which can be used
    | to perform tasks like text, image, and audio creation via agents.
    |
    */

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'key' => env('ANTHROPIC_API_KEY'),
        ],

        'azure' => [
            'driver' => 'azure',
            'key' => env('AZURE_OPENAI_API_KEY'),
            'url' => env('AZURE_OPENAI_URL'),
            'api_version' => env('AZURE_OPENAI_API_VERSION', '2024-10-21'),
            'deployment' => env('AZURE_OPENAI_DEPLOYMENT', 'gpt-4o'),
            'embedding_deployment' => env('AZURE_OPENAI_EMBEDDING_DEPLOYMENT', 'text-embedding-3-small'),
        ],

        'cohere' => [
            'driver' => 'cohere',
            'key' => env('COHERE_API_KEY'),
        ],

        'deepseek' => [
            'driver' => 'deepseek',
            'key' => env('DEEPSEEK_API_KEY'),
        ],

        'eleven' => [
            'driver' => 'eleven',
            'key' => env('ELEVENLABS_API_KEY'),
        ],

        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
        ],

        'groq' => [
            'driver' => 'groq',
            'key' => env('GROQ_API_KEY'),
        ],

        'jina' => [
            'driver' => 'jina',
            'key' => env('JINA_API_KEY'),
        ],

        'mistral' => [
            'driver' => 'mistral',
            'key' => env('MISTRAL_API_KEY'),
        ],

        'ollama' => [
            'driver' => 'ollama',
            'key' => env('OLLAMA_API_KEY', ''),
            'url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        ],

        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
        ],

        'openrouter' => [
            'driver' => 'openrouter',
            'key' => env('OPENROUTER_API_KEY'),
        ],

        'voyageai' => [
            'driver' => 'voyageai',
            'key' => env('VOYAGEAI_API_KEY'),
        ],

        'xai' => [
            'driver' => 'xai',
            'key' => env('XAI_API_KEY'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Project smart search (natural language listing filter)
    |--------------------------------------------------------------------------
    */

    'project_search' => [
        'model' => env('AI_PROJECT_SEARCH_MODEL', 'gpt-5.4-mini'),
        'reasoning_effort' => env('AI_PROJECT_SEARCH_REASONING_EFFORT', 'high'),
        'max_projects' => (int) env('AI_PROJECT_SEARCH_MAX_PROJECTS', 100),
        'max_content_chars' => (int) env('AI_PROJECT_SEARCH_MAX_CONTENT_CHARS', 2500),
        'summary_model' => env('AI_PROJECT_SEARCH_SUMMARY_MODEL', env('AI_PROJECT_SEARCH_MODEL', 'gpt-4o-mini')),
        'summary_max_chars' => (int) env('AI_PROJECT_SEARCH_SUMMARY_MAX_CHARS', 600),
        'group_summary_model' => env('AI_GROUP_SEARCH_SUMMARY_MODEL', env('AI_PROJECT_SEARCH_SUMMARY_MODEL', env('AI_PROJECT_SEARCH_MODEL', 'gpt-4o-mini'))),
        'group_summary_max_chars' => (int) env('AI_GROUP_SEARCH_SUMMARY_MAX_CHARS', 700),
        'group_summary_max_projects' => (int) env('AI_GROUP_SEARCH_SUMMARY_MAX_PROJECTS', 40),
        'tag_suggestion_model' => env('AI_PROJECT_TAG_SUGGESTION_MODEL', env('AI_PROJECT_SEARCH_SUMMARY_MODEL', 'gpt-4o-mini')),
        'cache_enabled' => env('AI_PROJECT_SEARCH_CACHE_ENABLED', true),
        'cache_ttl' => (int) env('AI_PROJECT_SEARCH_CACHE_TTL', 21600),
        'embedding_model' => env('AI_EMBEDDING_MODEL', 'text-embedding-3-small'),
        'embedding_dimensions' => (int) env('AI_EMBEDDING_DIMENSIONS', 1536),
        'embedding_batch_size' => (int) env('AI_EMBEDDING_BATCH_SIZE', 10),
        'embedding_query_timeout' => (int) env('AI_EMBEDDING_QUERY_TIMEOUT', 8),
        'embedding_index_timeout' => (int) env('AI_EMBEDDING_INDEX_TIMEOUT', 30),
        'semantic_top_k' => (int) env('AI_PROJECT_SEARCH_SEMANTIC_TOP_K', 40),
        'rrf_k' => (int) env('AI_PROJECT_SEARCH_RRF_K', 60),
        'search_log_retention_days' => (int) env('AI_PROJECT_SEARCH_LOG_RETENTION_DAYS', 120),
    ],

];

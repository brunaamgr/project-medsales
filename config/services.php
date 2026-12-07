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

    // Agenda do Google da Operação copiada (MC11, ADR 0012): domínios aceitos para o script da clínica.
    'operacao_google' => [
        'hosts' => array_values(array_filter(explode(',', (string) env('OPERACAO_GOOGLE_HOSTS', 'script.google.com')))),
    ],

    // Google Agenda da Operação da Pinhabel (PB11, ADR 0016): domínios aceitos para o script da clínica.
    'operacao_pinhabel_google' => [
        'hosts' => array_values(array_filter(explode(',', (string) env('OPERACAO_PINHABEL_GOOGLE_HOSTS', 'script.google.com')))),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

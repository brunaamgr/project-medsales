<?php

// Scripts do Comercial (ADR 0021): cópia do scripts da Pinhabel, com os textos de cada cliente.
return [
    'slug' => 'scripts',
    'name' => 'Scripts do Comercial',
    'version' => '1.0.0',
    'dependencies' => ['core'],
    'default_enabled' => false,
    'url' => 'scripts',
    'features' => [
        'painel' => ['name' => 'Scripts, vídeos e jornadas', 'default' => true],
    ],
    'permissions' => [
        'scripts.painel.view' => ['description' => 'Scripts do Comercial: consultar e copiar', 'feature' => 'painel'],
        'scripts.painel.manage' => ['description' => 'Scripts do Comercial: criar, editar e excluir', 'feature' => 'painel'],
    ],
];

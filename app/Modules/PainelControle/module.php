<?php

// Painel de Controle (ADR 0021): cópia do Painel Central da Pinhabel. Só lê: junta as consultas, as cirurgias e o
// financeiro que a Operação · linha Pinhabel já guarda, e os leads do Kommo (ADR 0022). Tem o dinheiro da clínica inteira, por isso uma permissão só.
return [
    'slug' => 'painelcontrole',
    'name' => 'Painel de Controle',
    'version' => '1.0.0',
    'dependencies' => ['core', 'operacao'],
    'default_enabled' => false,
    'url' => 'painel-controle',
    'features' => [
        'painel' => ['name' => 'Painel de Controle', 'default' => true, 'needs' => ['operacao.pinhabel_painel']],
    ],
    'permissions' => [
        'painelcontrole.painel.view' => ['description' => 'Painel de Controle: ver consultas, cirurgias, faturamento e despesas da clínica', 'feature' => 'painel'],
    ],
];

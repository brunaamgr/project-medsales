<?php

// Painel Comercial (ADR 0021, card GE3): metas, bonificação das vendedoras e previsão, lidos da Operação · linha
// Pinhabel. Mostra o ganho de cada vendedora: uma permissão só, da gestão.
return [
    'slug' => 'painelcomercial',
    'name' => 'Painel Comercial',
    'version' => '1.0.0',
    'dependencies' => ['core', 'operacao'],
    'default_enabled' => false,
    'url' => 'painel-comercial',
    'features' => [
        'painel' => ['name' => 'Painel Comercial', 'default' => true, 'needs' => ['operacao.pinhabel_painel']],
    ],
    'permissions' => [
        'painelcomercial.painel.manage' => ['description' => 'Painel Comercial: ver e configurar metas, bonificação e previsão de todas as vendedoras', 'feature' => 'painel'],
    ],
];

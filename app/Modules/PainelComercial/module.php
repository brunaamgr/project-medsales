<?php

// Painel Comercial (ADR 0021, cards GE3 e GE4): metas, bonificação das vendedoras e previsão, lidos da Operação · linha
// Pinhabel. A gestão vê todas; a vendedora, só o painel dela. A regra nova vem do módulo Bonificações, se o cliente tiver.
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
        'painelcomercial.individual.view' => ['description' => 'Painel Comercial: a vendedora vê a própria bonificação e o próprio plano de desenvolvimento', 'feature' => 'painel'],
    ],
];

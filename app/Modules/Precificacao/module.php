<?php

// Precificação (ADR 0021): cópia do sistema de preços da Pinhabel. Guarda salários, custos e propostas com nome de
// paciente: quem abre vê e edita tudo, como em produção. O selo "revisado" é de quem tem a permissão de revisão.
return [
    'slug' => 'precificacao',
    'name' => 'Precificação',
    'version' => '1.0.0',
    'dependencies' => ['core', 'operacao'],
    'default_enabled' => false,
    'url' => 'precificacao',
    'features' => [
        // A aba Estoque lê os injetáveis da Operação · linha Pinhabel.
        'painel' => ['name' => 'Simulador, propostas e custos', 'default' => true, 'needs' => ['operacao.pinhabel_painel']],
    ],
    'permissions' => [
        'precificacao.painel.manage' => ['description' => 'Precificação: ver e editar custos, salários, preços e propostas', 'feature' => 'painel'],
        'precificacao.revisao.manage' => ['description' => 'Precificação: dar o selo "revisado" nos cadastros', 'feature' => 'painel'],
    ],
];

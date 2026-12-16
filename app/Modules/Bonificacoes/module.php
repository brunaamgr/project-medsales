<?php

// Bonificações (ADR 0021): cópia do simulador da Pinhabel. Tem salário variável e metas de cada pessoa da equipe:
// uma permissão só, porque quem abre vê e edita tudo, como em produção.
return [
    'slug' => 'bonificacoes',
    'name' => 'Bonificações',
    'version' => '1.0.0',
    'dependencies' => ['core'],
    'default_enabled' => false,
    'url' => 'bonificacoes',
    'features' => [
        'painel' => ['name' => 'Simulador de bonificação', 'default' => true],
    ],
    'permissions' => [
        'bonificacoes.painel.manage' => ['description' => 'Bonificações: ver e editar metas e valores de toda a equipe', 'feature' => 'painel'],
    ],
];

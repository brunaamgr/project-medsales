<?php

/*
 * Ponto de partida dos perfis de cada cliente; o Super Adm ajusta na tela Perfis.
 * Super Adm não aparece aqui: tem sempre tudo que foi contratado.
 */
return [
    // Nunca vão para Adm ou Comum.
    'super_only' => [
        'core.role.view', 'core.role.manage', 'core.branding.manage', 'core.security.manage', 'core.billing.manage', 'core.audit.export',
        'core.usuario.reset_mfa', 'core.tenant.manage', 'core.module.manage',
    ],

    // Prefixo que o Comum nunca recebe.
    'comum_blocked_prefix' => 'core.',

    'defaults' => [
        'adm' => [
            'scope' => 'tenant',
            // "*" = todas as permissões de módulos de negócio.
            'permissions' => ['*', 'core.usuario.view', 'core.usuario.create', 'core.usuario.update', 'core.usuario.suspend', 'core.usuario.reset_password'],
        ],
        'comum' => [
            'scope' => 'unit',
            // Operação copiada (ADR 0012): telas do atendimento.
            'permissions' => [
                'operacao.agendamentos.view', 'operacao.orcamentos.view', 'operacao.orcamentos_abertos.view', 'operacao.exames.view', 'operacao.manual.view',
                // Operação da Pinhabel (ADR 0015): agenda e guia, como o perfil "só agenda + guia" do legado.
                'operacao.pinhabel_agendamento.view', 'operacao.pinhabel_guia.view',
                // Painel individual (GE4): só abre para quem a gestão ligou a uma vendedora, e só com os dados dela.
                'painelcomercial.individual.view',
            ],
        ],
    ],
];

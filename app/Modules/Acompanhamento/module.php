<?php

use App\Modules\Acompanhamento\Telas;

// Acompanhamento (ADR 0019): módulo próprio, com as cópias da produção de cada clínica como linhas de submódulos.
// Linha Mychelle: o app de acompanhamento da Dra. Mychelle copiado da produção (ADR 0013). Ele usa a agenda,
// o cadastro e o agendar da Operação · linha Mychelle, por isso a base da linha exige esses cards (needs).
// A URL continua /operacao/acompanhamento para não quebrar links nem as telas copiadas.
return [
    'slug' => 'acompanhamento',
    'name' => 'Acompanhamento',
    'version' => '1.0.0',
    'dependencies' => ['core', 'operacao'],
    'default_enabled' => false,
    'url' => 'operacao/acompanhamento',
    'groups' => [
        'mychelle' => ['name' => 'Linha Mychelle', 'description' => 'Cópia do Acompanhamento da Dra. Mychelle: pacientes em programa, atendimentos, ficha e configurações.'],
    ],
    'features' => Telas::funcionalidades(),
    'permissions' => [
        'acompanhamento.painel.view' => ['description' => 'Acompanhamento: Início, agenda e pacientes', 'feature' => 'painel'],
        'acompanhamento.pacientes.manage' => ['description' => 'Acompanhamento: cadastrar, arquivar e reativar pacientes', 'feature' => 'pacientes'],
        'acompanhamento.atendimento.manage' => ['description' => 'Acompanhamento: criar atendimento e mexer nele pela ficha (anamnese, plano, queixas e próximas consultas)', 'feature' => 'atendimento'],
        'acompanhamento.configuracoes.manage' => ['description' => 'Acompanhamento: Configurações (tipos, protocolos, molde da agenda, receituário e mensagens)', 'feature' => 'configuracoes'],
    ],
    // Antes do ADR 0019 o Acompanhamento era a funcionalidade operacao.acompanhamento: os perfis levam as permissões.
    'renamed' => [
        'operacao.acompanhamento.view' => 'acompanhamento.painel.view',
        'operacao.acompanhamento_pacientes.manage' => 'acompanhamento.pacientes.manage',
        'operacao.acompanhamento_atendimento.manage' => 'acompanhamento.atendimento.manage',
        'operacao.acompanhamento_config.manage' => 'acompanhamento.configuracoes.manage',
    ],
];

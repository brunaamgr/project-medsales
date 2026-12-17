<?php

use App\Modules\Operacao\Pinhabel\Legado\Telas;

/*
 * Papéis de sistema: escopo => permissões. É dado, não código: clientes com
 * necessidade própria ganham papel customizado (A02), nunca um if.
 */

// Operação copiada do legado (ADR 0012): uma permissão por tela, a engrenagem e as saídas dos sócios.
$painel = [
    'operacao.agendamentos.view', 'operacao.orcamentos.view', 'operacao.orcamentos_abertos.view', 'operacao.exames.view',
    'operacao.entradas.view', 'operacao.saidas.view', 'operacao.painel_central.view', 'operacao.resumo_financeiro.view',
    'operacao.manual.view', 'operacao.estoque.view', 'operacao.estoque_lotes.view', 'operacao.configuracoes.manage',
    'operacao.saidas_socios.view',
    // Acompanhamento copiado (ADR 0013), módulo próprio desde o ADR 0019: uma permissão por área.
    'acompanhamento.painel.view', 'acompanhamento.pacientes.manage', 'acompanhamento.configuracoes.manage',
    'acompanhamento.atendimento.manage',
    // Pré-anamnese copiada (ADR 0014), módulo próprio desde o ADR 0020: ver as respostas e editar as perguntas.
    'preanamnese.respostas.view', 'preanamnese.editor.manage',
];
// Operação copiada da Pinhabel (ADR 0015): uma permissão por card do hub e a engrenagem.
$painelPinhabel = [
    ...array_keys(Telas::permissoes()),
    'operacao.pinhabel_configuracoes.manage',
];
$painelPinhabelAtendimento = ['operacao.pinhabel_agendamento.view', 'operacao.pinhabel_guia.view'];
$painelAtendimento = ['operacao.agendamentos.view', 'operacao.orcamentos.view', 'operacao.orcamentos_abertos.view', 'operacao.exames.view', 'operacao.manual.view', 'acompanhamento.painel.view', 'acompanhamento.pacientes.manage'];

// Sistemas externos que viraram módulos (ADR 0021). Bonificações, Painel Comercial, Painel de Controle e Precificação têm ganho de pessoas,
// faturamento e custos da clínica: só a Administração.
$processosConsulta = ['processos.painel.view', 'scripts.painel.view'];
$processosEdicao = [...$processosConsulta, 'processos.painel.manage', 'scripts.painel.manage'];

// Painel individual da vendedora (GE4): só abre para quem a gestão ligou a uma vendedora, e só com os dados dela.
$vendedora = ['painelcomercial.individual.view'];

$usuarios = [
    'core.usuario.view', 'core.usuario.create', 'core.usuario.update', 'core.usuario.suspend', 'core.usuario.reset_password',
    'core.audit.view',
];

return [
    // Sem permissões dentro de tenants; o painel da plataforma é decisão em aberto.
    'platform_admin' => ['name' => 'Administração da plataforma', 'level' => 100, 'grants' => []],

    // Super Adm do cliente: tudo que existir, limitado ao que foi contratado.
    'tenant_owner' => ['name' => 'Super Adm', 'level' => 90, 'grants_all_except' => ['core.tenant.manage', 'core.module.manage'], 'grants' => []],

    'tenant_admin' => ['name' => 'Administração', 'level' => 80, 'grants' => ['tenant' => [...$usuarios, ...$painel, ...$painelPinhabel, ...$processosEdicao, 'bonificacoes.painel.manage', 'painelcomercial.painel.manage', 'painelcontrole.painel.view', 'precificacao.painel.manage', 'precificacao.revisao.manage'], 'own' => $vendedora]],

    'manager' => ['name' => 'Gestão', 'level' => 60, 'grants' => ['tenant' => [...$painelAtendimento, 'operacao.painel_central.view', 'operacao.estoque.view', 'acompanhamento.configuracoes.manage', 'acompanhamento.atendimento.manage', 'preanamnese.respostas.view', ...$processosEdicao], 'own' => $vendedora]],

    'doctor' => ['name' => 'Médico(a)', 'level' => 50, 'grants' => ['tenant' => ['operacao.agendamentos.view', 'operacao.exames.view', 'operacao.manual.view', 'acompanhamento.painel.view', 'acompanhamento.pacientes.manage', 'acompanhamento.configuracoes.manage', 'acompanhamento.atendimento.manage', 'preanamnese.respostas.view', 'preanamnese.editor.manage', 'processos.painel.view']]],

    'nurse' => ['name' => 'Enfermagem', 'level' => 40, 'grants' => ['tenant' => ['operacao.agendamentos.view', 'operacao.exames.view', 'operacao.estoque.view', 'operacao.manual.view', 'acompanhamento.painel.view', 'preanamnese.respostas.view', 'processos.painel.view']]],

    'reception' => ['name' => 'Recepção', 'level' => 30, 'grants' => ['tenant' => [...$painelAtendimento, ...$painelPinhabelAtendimento, ...$processosConsulta], 'own' => $vendedora]],

    // Telas financeiras do painel copiado (ADR 0012); o resto entra com o módulo Financeiro.
    'finance' => ['name' => 'Financeiro', 'level' => 30, 'grants' => ['tenant' => [
        'operacao.entradas.view', 'operacao.saidas.view', 'operacao.painel_central.view', 'operacao.resumo_financeiro.view', 'operacao.manual.view',
    ]]],

    // Só leitura: o Resumo Financeiro não grava nada.
    'auditor' => ['name' => 'Auditoria', 'level' => 30, 'grants' => ['tenant' => ['core.audit.view', 'operacao.resumo_financeiro.view']]],

    // Permissões do portal entram no AC02.
    'patient' => ['name' => 'Paciente', 'level' => 10, 'grants' => []],

    // API keys entram com as integrações; sem login humano.
    'integration' => ['name' => 'Integração', 'level' => 0, 'grants' => []],
];

<?php

use App\Modules\Operacao\Legado\Telas;
use App\Modules\Operacao\Pinhabel\Legado\Telas as TelasPinhabel;

// Operação (ADR 0018): um módulo só, com as cópias da produção de cada clínica como linhas de submódulos.
// Linha Mychelle (ADR 0012) em /operacao; linha Pinhabel (ADR 0015) na parte Pinhabel, em /operacao/pinhabel.
// Cada card do hub é uma funcionalidade que a plataforma libera por cliente; a tela pede ainda a permissão do perfil.
// Nenhuma tela é igual entre as linhas (comparação do OP10), por isso cada uma tem os próprios submódulos.
// O Acompanhamento e a Pré-anamnese saíram daqui para módulos próprios (ADR 0019 e 0020).
return [
    'slug' => 'operacao',
    'name' => 'Operação',
    'version' => '2.0.0',
    'dependencies' => ['core'],
    'default_enabled' => false,
    'parts' => [
        // Rotas "operacao_pinhabel.*", views "operacao_pinhabel::" e configuração na plataforma com esse nome.
        'operacao_pinhabel' => ['dir' => 'Pinhabel', 'url' => 'operacao/pinhabel', 'name' => 'Operação · Linha Pinhabel'],
    ],
    'groups' => [
        'mychelle' => ['name' => 'Linha Mychelle', 'description' => 'Cópia da Operação da Dra. Mychelle: consultas, orçamentos, financeiro, exames e estoque.'],
        'pinhabel' => ['name' => 'Linha Pinhabel', 'description' => 'Cópia da Operação da Clínica Pinhabel: cirurgias, vendas, injetáveis e financeiro.'],
    ],
    'features' => [
        // Linha Mychelle: hub "Gestão Operacional", engrenagem e cadastros. Base dos cards da linha.
        'painel' => ['name' => 'Painel da Operação · Mychelle', 'default' => false, 'essential' => true, 'group' => 'mychelle'],
        ...Telas::funcionalidades(),

        // Linha Pinhabel: hub "Gestão Operacional", engrenagem, auditoria e cadastros. Base dos cards da linha.
        'pinhabel_painel' => ['name' => 'Painel da Operação · Pinhabel', 'default' => false, 'inherits' => 'operacao_pinhabel.painel', 'group' => 'pinhabel'],
        ...TelasPinhabel::funcionalidades(),
    ],
    'permissions' => [
        // Linha Mychelle: uma permissão por tela (Op.TELAS do legado), a engrenagem e as saídas dos sócios.
        ...Telas::permissoesDoManifesto(),
        'operacao.configuracoes.manage' => ['description' => 'Painel: Configurações (engrenagem)', 'feature' => 'painel'],
        'operacao.saidas_socios.view' => ['description' => 'Painel: ver saídas dos sócios (distribuição de lucros)', 'feature' => 'saidas'],

        // Linha Pinhabel: uma permissão por card e sub-card do hub (chaves do legado) e a engrenagem.
        ...TelasPinhabel::permissoesDoManifesto(),
        'operacao.pinhabel_configuracoes.manage' => ['description' => 'Painel Pinhabel: Configurações (engrenagem) e Auditoria', 'feature' => 'pinhabel_painel'],
    ],
    // Antes do ADR 0018 a Pinhabel era o módulo operacao_pinhabel: os perfis levam as permissões para os nomes novos.
    'renamed' => [
        ...TelasPinhabel::renomeadas(),
        'operacao_pinhabel.configuracoes.manage' => 'operacao.pinhabel_configuracoes.manage',
    ],
];

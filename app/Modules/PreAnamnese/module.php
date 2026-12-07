<?php

// Pré-anamnese (ADR 0020): módulo próprio, sem linhas. A cópia da produção da Mychelle (ADR 0014) já é
// configurável por cliente (perguntas, cabeçalho, rodapé e marca), então os submódulos servem a qualquer clínica.
// Não depende da Operação. Endereços de sempre: /pre-anamnese (público) e /operacao/pre-anamnese (equipe).
return [
    'slug' => 'preanamnese',
    'name' => 'Pré-anamnese',
    'version' => '1.0.0',
    'dependencies' => ['core'],
    'default_enabled' => false,
    'url' => 'operacao/pre-anamnese',
    'features' => [
        // Base: a página pública da paciente, o envio e os anexos.
        'formulario' => ['name' => 'Formulário da paciente', 'default' => false, 'inherits' => 'operacao.preanamnese'],
        // A equipe lê as fichas e abre os anexos.
        'respostas' => ['name' => 'Respostas', 'default' => false, 'requires' => 'formulario', 'inherits' => 'operacao.preanamnese'],
        // A engrenagem das Respostas: editar as perguntas, o cabeçalho e o rodapé.
        'editor' => ['name' => 'Editor de perguntas', 'default' => false, 'requires' => 'respostas', 'inherits' => 'operacao.preanamnese'],
    ],
    'permissions' => [
        'preanamnese.respostas.view' => ['description' => 'Pré-anamnese: ver as respostas e abrir os anexos', 'feature' => 'respostas'],
        'preanamnese.editor.manage' => ['description' => 'Pré-anamnese: editar as perguntas do formulário', 'feature' => 'editor'],
    ],
    // Antes do ADR 0020 a Pré-anamnese era a funcionalidade operacao.preanamnese: os perfis levam as permissões.
    'renamed' => [
        'operacao.preanamnese.view' => 'preanamnese.respostas.view',
        'operacao.preanamnese.manage' => 'preanamnese.editor.manage',
    ],
];

<?php

// Processos e Rotinas (ADR 0021): cópia do poperotinas da Pinhabel. Serve a qualquer clínica: os POPs, as rotinas
// e a jornada são dados de cada cliente. A senha do modo gestor virou a permissão "editar".
return [
    'slug' => 'processos',
    'name' => 'Processos e Rotinas',
    'version' => '1.0.0',
    'dependencies' => ['core'],
    'default_enabled' => false,
    'url' => 'processos',
    'features' => [
        'painel' => ['name' => 'POPs, rotinas e jornada do paciente', 'default' => true],
    ],
    'permissions' => [
        'processos.painel.view' => ['description' => 'Processos e Rotinas: consultar, marcar a rotina do dia e sugerir POP', 'feature' => 'painel'],
        'processos.painel.manage' => ['description' => 'Processos e Rotinas: editar POPs, rotinas e jornada e aprovar sugestões', 'feature' => 'painel'],
    ],
];

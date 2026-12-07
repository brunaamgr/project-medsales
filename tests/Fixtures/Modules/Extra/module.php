<?php

// Módulo só de teste: cobre liberação de outro módulo, funcionalidade "em breve" e dependência entre funcionalidades.
return [
    'slug' => 'extra',
    'name' => 'Extra',
    'dependencies' => ['core'],
    'features' => [
        'um' => ['name' => 'Um', 'default' => true],
        'dois' => ['name' => 'Dois'],
        // Depende de outra funcionalidade: cobre o "requires".
        'relatorio' => ['name' => 'Relatório extra', 'requires' => 'dois'],
        'breve' => ['name' => 'Breve', 'available' => false],
    ],
    'permissions' => [
        'extra.um.view' => ['description' => 'Ver um', 'feature' => 'um'],
    ],
];

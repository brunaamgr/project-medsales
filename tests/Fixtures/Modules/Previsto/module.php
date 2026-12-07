<?php

// Módulo só de teste: previsto, sem nenhuma tela pronta.
return [
    'slug' => 'previsto',
    'name' => 'Previsto',
    'dependencies' => ['core'],
    'features' => [
        'diario' => ['name' => 'Diário', 'default' => true, 'available' => false],
        'plano' => ['name' => 'Plano', 'default' => true, 'available' => false],
    ],
];

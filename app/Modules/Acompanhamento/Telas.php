<?php

namespace App\Modules\Acompanhamento;

/**
 * Submódulos do Acompanhamento (ADR 0019): cada tela do painel copiado é uma funcionalidade liberada por cliente.
 * As telas são uma página React só; o caminho diz qual tela abre e, por ele, qual funcionalidade ela pede.
 */
final class Telas
{
    /** Funcionalidade => nome, base e caminho do painel (como o legado via, "/painel/..."). */
    public const TELAS = [
        'painel' => ['label' => 'Início e agenda', 'requires' => null],
        'pacientes' => ['label' => 'Pacientes', 'requires' => 'painel'],
        'atendimento' => ['label' => 'Novo atendimento', 'requires' => 'pacientes'],
        'ficha' => ['label' => 'Ficha da paciente', 'requires' => 'pacientes'],
        'configuracoes' => ['label' => 'Configurações', 'requires' => 'painel'],
    ];

    /**
     * Itens de "features" do manifesto. Todas nascem ligadas em quem tinha o Acompanhamento dentro da Operação.
     * A base exige a Operação · linha Mychelle: a agenda e o cadastro são os dela, e o agendar abre Agendamentos.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function funcionalidades(): array
    {
        $features = [];
        foreach (self::TELAS as $tela => $info) {
            $features[$tela] = [
                'name' => $info['label'].' · Mychelle',
                'default' => false,
                'requires' => $info['requires'],
                'inherits' => 'operacao.acompanhamento',
                'group' => 'mychelle',
                ...($info['requires'] === null ? ['needs' => ['operacao.painel', 'operacao.agendamentos']] : []),
            ];
        }

        return $features;
    }

    /**
     * Qual funcionalidade a tela do caminho pede ("" é o Início). Tela ainda não copiada fica com a base:
     * ela só mostra em qual card entra.
     */
    public static function funcionalidadeDoCaminho(string $resto): string
    {
        $resto = trim($resto, '/');

        return match (true) {
            $resto === 'pacientes' => 'pacientes',
            $resto === 'pacientes/nova' => 'atendimento',
            preg_match('#^pacientes/[0-9A-Za-z]{26}$#', $resto) === 1 => 'ficha',
            $resto === 'configuracoes' => 'configuracoes',
            default => 'painel',
        };
    }
}

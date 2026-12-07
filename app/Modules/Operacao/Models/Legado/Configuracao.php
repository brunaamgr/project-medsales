<?php

namespace App\Modules\Operacao\Models\Legado;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração da clínica, chave e valor (legado: operacao_configuracoes).
 *
 * @property string $chave
 * @property string|null $valor
 */
#[Table('op_configuracoes')]
#[Fillable(['chave', 'valor'])]
class Configuracao extends Model
{
    use BelongsToTenant;

    /** Valores padrão do legado, devolvidos quando a clínica ainda não gravou nada. */
    public const PADROES = ['dia_corte_cartao' => '8'];

    /** Chaves que as telas copiadas gravam. Outras são recusadas. */
    public const CHAVES = ['dia_corte_cartao', 'agenda_emails', 'link_preanamnese', 'link_termos', 'agenda_regras'];

    /**
     * Regras da agenda (JSON em "agenda_regras"), só com os campos conhecidos e no tipo certo.
     *
     * @param  array<mixed>  $regras
     * @return array{tiposPorProfissional: array<string, list<string>>, profissionalPadrao: string|null, valorConsulta: float|null, valorCheckup: float|null, valorReserva: float|null}
     */
    public static function regrasDaAgenda(array $regras): array
    {
        $tipos = [];
        foreach (is_array($regras['tiposPorProfissional'] ?? null) ? $regras['tiposPorProfissional'] : [] as $nome => $lista) {
            if (is_string($nome) && trim($nome) !== '' && is_array($lista)) {
                $tipos[trim($nome)] = array_values(array_filter(array_map(fn ($t): string => is_scalar($t) ? trim((string) $t) : '', $lista)));
            }
        }
        $numero = fn (string $k): ?float => isset($regras[$k]) && is_numeric($regras[$k]) && (float) $regras[$k] > 0 ? (float) $regras[$k] : null;
        $padrao = $regras['profissionalPadrao'] ?? null;

        return [
            'tiposPorProfissional' => $tipos,
            'profissionalPadrao' => is_string($padrao) && trim($padrao) !== '' ? trim($padrao) : null,
            'valorConsulta' => $numero('valorConsulta'),
            'valorCheckup' => $numero('valorCheckup'),
            'valorReserva' => $numero('valorReserva'),
        ];
    }

    /** @return array<string, string|null> */
    public static function todas(): array
    {
        $out = self::PADROES;
        foreach (self::query()->get(['chave', 'valor']) as $row) {
            $out[$row->chave] = $row->valor;
        }

        return $out;
    }
}

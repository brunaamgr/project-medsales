<?php

namespace App\Modules\PainelComercial\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Metas e percentuais de um mês (legado: config-AAAA-MM). Mês sem linha própria usa a última salva antes dele; se não
 * houver, a mais recente de todas. Percentuais em %: 0.5 é 0,5%.
 *
 * @phpstan-type Meta array{faturamento: float, tm: float}
 * @phpstan-type Percentuais array{cirurgia_minima: float, cirurgia_ideal: float, cirurgia_superada: float, consulta: float, produto: float, protocolo: float, aplicacao: float, meta_extra: float}
 * @phpstan-type Metas array{minima: Meta, ideal: Meta, superada: Meta, percentuais: Percentuais, extras: list<array{descricao: string, atingida: bool}>}
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $mes AAAA-MM
 * @property Metas $metas
 * @property int $revisao
 */
#[Table('painelcomercial_metas')]
class MetasDoMes extends Model
{
    use BelongsToTenant;

    /** Percentuais de produção. As metas começam em zero: nível sem meta nunca é atingido. */
    public const PADRAO = [
        'minima' => ['faturamento' => 0.0, 'tm' => 0.0],
        'ideal' => ['faturamento' => 0.0, 'tm' => 0.0],
        'superada' => ['faturamento' => 0.0, 'tm' => 0.0],
        'percentuais' => [
            'cirurgia_minima' => 0.5, 'cirurgia_ideal' => 0.8, 'cirurgia_superada' => 1.0,
            'consulta' => 5.0, 'produto' => 5.0, 'protocolo' => 1.0, 'aplicacao' => 50.0, 'meta_extra' => 100.0,
        ],
    ];

    protected $guarded = ['tenant_id'];

    /** A linha que vale para o mês; sem mês, a mais recente. */
    public static function doMes(?string $mes): ?self
    {
        $anterior = $mes === null ? null : self::query()->where('mes', '<=', $mes)->orderByDesc('mes')->first();

        return $anterior ?? self::query()->orderByDesc('mes')->first();
    }

    /** @return Metas as metas que valem para o mês; sem mês, as mais recentes */
    public static function valores(?string $mes): array
    {
        return self::completar(self::doMes($mes)->metas ?? []);
    }

    /**
     * @param  array<array-key, mixed>  $metas
     * @return Metas só os campos conhecidos, como número, com o padrão no que faltar
     */
    public static function completar(array $metas): array
    {
        $limpas = self::PADRAO;
        foreach ($limpas as $grupo => $campos) {
            foreach (array_keys($campos) as $campo) {
                $valor = is_array($metas[$grupo] ?? null) ? ($metas[$grupo][$campo] ?? null) : null;
                if (is_numeric($valor)) {
                    $limpas[$grupo][$campo] = (float) $valor;
                }
            }
        }
        $extras = [];
        foreach (is_array($metas['extras'] ?? null) ? $metas['extras'] : [] as $extra) {
            $extras[] = ['descricao' => trim((string) ($extra['descricao'] ?? '')), 'atingida' => (bool) ($extra['atingida'] ?? false)];
        }

        /** @var Metas */
        return $limpas + ['extras' => $extras];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['metas' => 'array', 'revisao' => 'integer'];
    }
}

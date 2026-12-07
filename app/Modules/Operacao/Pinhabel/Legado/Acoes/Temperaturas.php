<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use App\Modules\Operacao\Pinhabel\Models\Temperatura;
use Illuminate\Support\Facades\Auth;

/**
 * Temperatura da geladeira dos injetáveis (PB06), como o lib/mounjaro.mjs do legado: faixa
 * padrão de 2 a 8 ºC. Corrigir uma leitura é da gestão (quem não é consultora, a mesma regra
 * que a tela usa para mostrar o lápis); a faixa gravada não muda na correção.
 */
final readonly class Temperaturas
{
    use Dados;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function registrarTemperatura(array $dados): array
    {
        $temp = $this->temperatura($dados);
        $min = $this->faixa($dados['faixa_min'] ?? null, 2);
        $max = $this->faixa($dados['faixa_max'] ?? null, 8);

        $leitura = Temperatura::query()->create([
            'local' => $this->texto($dados, 'local', 120) ?? 'Geladeira principal',
            'temperatura' => $temp,
            'faixa_min' => $min,
            'faixa_max' => $max,
            'dentro_faixa' => $temp >= $min && $temp <= $max,
            'data' => $this->data($dados['data'] ?? null) ?? self::hoje(),
            'hora' => $this->texto($dados, 'hora', 10),
            'operador' => $this->operador() ?? $this->texto($dados, 'operador'),
            'observacoes' => $this->texto($dados, 'observacoes', 2000),
        ]);

        return ['ok' => true, 'id' => $leitura->public_id, 'dentro_faixa' => $leitura->dentro_faixa];
    }

    /**
     * Leituras mais recentes primeiro (opcional: só de um local).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarTemperaturas(array $dados): array
    {
        $local = $this->texto($dados, 'local', 120);
        $consulta = Temperatura::query()->orderByDesc('data')->orderByDesc('created_at')->orderByDesc('id');
        if ($local !== null) {
            $consulta->where('local', $local);
        }

        $itens = $consulta->get()->map(fn (Temperatura $t): array => [
            'id' => $t->public_id,
            'local' => $t->local,
            'temperatura' => (float) $t->temperatura,
            'faixa_min' => (float) $t->faixa_min,
            'faixa_max' => (float) $t->faixa_max,
            'dentro_faixa' => $t->dentro_faixa,
            'data' => $t->data->toDateString(),
            'hora' => (string) $t->hora,
            'operador' => (string) $t->operador,
            'observacoes' => (string) $t->observacoes,
        ])->all();

        return ['ok' => true, 'itens' => $itens];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarTemperatura(array $dados): array
    {
        if (! $this->ehGestao()) {
            throw new AcaoRecusada('sem permissão', 403);
        }
        $id = $this->texto($dados, 'id', 40) ?? throw new AcaoRecusada('id obrigatório');
        $leitura = Temperatura::query()->where('public_id', $id)->first() ?? throw new AcaoRecusada('leitura não encontrada');
        $temp = $this->temperatura($dados);

        $antes = [
            'temperatura' => (float) $leitura->temperatura, 'data' => $leitura->data->toDateString(),
            'hora' => $leitura->hora, 'observacoes' => $leitura->observacoes,
        ];
        $patch = ['temperatura' => $temp, 'dentro_faixa' => $temp >= (float) $leitura->faixa_min && $temp <= (float) $leitura->faixa_max];
        if ($this->texto($dados, 'data', 20) !== null) {
            $patch['data'] = $this->data($dados['data']);
        }
        if (array_key_exists('hora', $dados)) {
            $patch['hora'] = $this->texto($dados, 'hora', 10);
        }
        if (array_key_exists('observacoes', $dados)) {
            $patch['observacoes'] = $this->texto($dados, 'observacoes', 2000);
        }
        $leitura->update($patch);
        $this->audit->record('operacao_pinhabel.injetaveis.temperatura_corrigida', $leitura, before: $antes, after: $patch);

        return ['ok' => true, 'id' => $leitura->public_id, 'dentro_faixa' => $leitura->dentro_faixa];
    }

    /** Gestão = quem não está marcada como consultora (regra do legado e do lápis da tela). */
    private function ehGestao(): bool
    {
        $user = Auth::user();

        return $user instanceof User && Pessoa::query()->where('user_id', $user->id)->first()?->consultora !== true;
    }

    /** @param array<string, mixed> $dados */
    private function temperatura(array $dados): float
    {
        $valor = $dados['temperatura'] ?? null;
        $texto = is_scalar($valor) ? str_replace(',', '.', trim((string) $valor)) : '';
        if (! is_numeric($texto) || abs((float) $texto) > 100) {
            throw new AcaoRecusada('temperatura obrigatória');
        }

        return round((float) $texto, 2);
    }

    private function faixa(mixed $valor, float $padrao): float
    {
        return $valor === null || $valor === '' ? $padrao : $this->numeroBR($valor);
    }
}

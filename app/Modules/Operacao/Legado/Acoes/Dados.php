<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Users\Models\User;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\Paciente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Leitura dos dados que as telas copiadas mandam (JSON livre) e o que toda ação usa: paciente, operador, hoje. */
trait Dados
{
    /** @param array<string, mixed> $dados */
    private function texto(array $dados, string $campo, int $max = 255): ?string
    {
        $valor = $dados[$campo] ?? null;
        if (! is_scalar($valor)) {
            return null;
        }
        $texto = trim((string) $valor);
        if (mb_strlen($texto) > $max) {
            throw new AcaoRecusada("{$campo}: no máximo {$max} caracteres");
        }

        return $texto === '' ? null : $texto;
    }

    /** @param array<string, mixed> $dados */
    private function inteiro(array $dados, string $campo): int
    {
        $valor = $dados[$campo] ?? 0;

        return is_numeric($valor) ? max(-1000000, min(1000000, (int) $valor)) : 0;
    }

    /** @param array<string, mixed> $dados */
    private function data(array $dados, string $campo): ?string
    {
        $valor = $dados[$campo] ?? null;
        $data = is_string($valor) ? substr($valor, 0, 10) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1 && checkdate((int) substr($data, 5, 2), (int) substr($data, 8, 2), (int) substr($data, 0, 4)) ? $data : null;
    }

    /** @param array<string, mixed> $dados */
    private function hora(array $dados, string $campo): ?string
    {
        $valor = $dados[$campo] ?? null;

        return is_string($valor) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', trim($valor)) === 1 ? substr(trim($valor), 0, 5) : null;
    }

    /**
     * Valor em reais: vazio ou nulo vira null; número fora da faixa é recusado.
     *
     * @param  array<string, mixed>  $dados
     */
    private function valor(array $dados, string $campo): ?float
    {
        $valor = $dados[$campo] ?? null;
        if ($valor === null || $valor === '') {
            return null;
        }
        if (! is_numeric($valor) || abs((float) $valor) > 9999999999) {
            throw new AcaoRecusada("{$campo}: valor inválido");
        }

        return round((float) $valor, 2);
    }

    /** @param array<string, mixed> $dados */
    private function id(array $dados, string $campo): string
    {
        return $this->texto($dados, $campo, 26) ?? throw new AcaoRecusada("{$campo} obrigatório");
    }

    /**
     * Tipo de catálogo: o identificador usado pelas telas (ex.: tipos_consulta).
     *
     * @param  array<string, mixed>  $dados
     */
    private function tipo(array $dados, string $erro): string
    {
        $tipo = $dados['tipo'] ?? null;
        if (! is_string($tipo) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $tipo) !== 1) {
            throw new AcaoRecusada($erro);
        }

        return $tipo;
    }

    /**
     * P#### da paciente: o enviado pela tela ou, sem ele, o único cadastro com o mesmo nome.
     * Sem cadastro único, recusa (no legado isso evitou registros sem paciente).
     */
    private function codigoDaPaciente(mixed $id, string $nome): string
    {
        if (is_string($id) && trim($id) !== '') {
            return mb_substr(trim($id), 0, 20);
        }
        if ($nome === '') {
            throw new AcaoRecusada('nome da paciente obrigatório');
        }

        $codigos = Paciente::query()->where('nome_busca', Paciente::normalizarNome($nome))->pluck('codigo');

        return match ($codigos->count()) {
            1 => (string) $codigos->first(),
            0 => throw new AcaoRecusada('paciente "'.$nome.'" não está cadastrada com P####. Selecione no autocomplete ou cadastre antes de lançar.'),
            default => throw new AcaoRecusada('paciente "'.$nome.'" tem '.$codigos->count().' cadastros distintos. Escolha a certa no autocomplete (o dropdown mostra o P####).'),
        };
    }

    /** Quem está logada (o "operador" do legado). */
    private function operador(): ?string
    {
        $user = Auth::user();

        return $user instanceof User ? $user->name : null;
    }

    private function hoje(): string
    {
        return now(config()->string('app.display_timezone'))->format('Y-m-d');
    }

    /** Palavras ignoradas ao comparar nomes (o legado faz igual). */
    private static function conectivo(string $t): bool
    {
        return in_array($t, ['da', 'de', 'do', 'das', 'dos', 'e'], true);
    }

    /**
     * Com código e nome: o código da paciente ou registros antigos sem código (o nome desempata).
     * Só com código: só o código (sem isso viriam os registros sem código de todas as pacientes).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function daPaciente(Builder $query, ?string $id, bool $temNome): Builder
    {
        if ($id !== null && $temNome) {
            return $query->where(fn (Builder $w) => $w->where('paciente_codigo', $id)->orWhereNull('paciente_codigo'));
        }

        return $id !== null ? $query->where('paciente_codigo', $id) : $query;
    }

    private static function normalizar(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }

    /** @return list<string> */
    private static function tokens(string $nome): array
    {
        return array_values(array_filter(preg_split('/\s+/', self::normalizar($nome)) ?: [], fn (string $t): bool => $t !== '' && ! self::conectivo($t)));
    }
}

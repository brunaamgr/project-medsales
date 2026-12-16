<?php

namespace App\Modules\Bonificacoes\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Modules\Bonificacoes\Models\Copia;
use App\Modules\Bonificacoes\Models\Estado;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Shared\Legado\PaginaCopiada;
use App\Shared\Support\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use stdClass;

/**
 * Simulador de bonificação (ADR 0021). A conta é toda da tela, como em produção; o servidor guarda o estado do
 * cliente e as cópias. Diferença: gravar exige a revisão que a tela leu, para uma aba não apagar a outra.
 */
final readonly class BonificacoesController
{
    private const MAX_BYTES = 2_000_000;

    /** Cópias guardadas por cliente; as mais velhas saem. */
    private const MAX_COPIAS = 50;

    public function __construct(private AuditLogger $audit, private PaginaCopiada $pagina) {}

    public function pagina(): Response
    {
        return $this->pagina->servir(__DIR__.'/../../Paginas/bonificacoes.html', [
            'apiUrl' => route('bonificacoes.estado', absolute: false),
            'copiasUrl' => route('bonificacoes.copias', absolute: false),
        ], ['--navy' => 'cor', '--navy2' => 'escura', '--azul-claro' => 'clara']);
    }

    public function estado(): JsonResponse
    {
        $estado = Estado::query()->first();

        return response()->json(['ok' => true, 'estado' => $estado?->estado, 'versao' => $estado?->versao, 'revisao' => $estado === null ? 0 : $estado->revisao]);
    }

    public function salvar(Request $request): JsonResponse
    {
        try {
            $novo = $this->conferir($request);
            $revisao = $request->integer('revisao');

            return Transaction::run(function () use ($request, $novo, $revisao): JsonResponse {
                $estado = Estado::query()->lockForUpdate()->first();
                if (($estado === null ? 0 : $estado->revisao) !== $revisao) {
                    throw new AcaoRecusada('Os dados foram alterados em outra aba ou por outra pessoa.', 409);
                }
                $estado ??= new Estado;
                $estado->fill(['estado' => $novo, 'versao' => max(0, $request->integer('versao')), 'revisao' => $revisao + 1, 'atualizado_em' => now()])->save();
                // A tela grava a cada campo: a auditoria guarda só a primeira gravação e o resumo, nunca os valores.
                if ($revisao === 0) {
                    $this->audit->record('bonificacoes.criado', $estado);
                }

                return response()->json(['ok' => true, 'revisao' => $estado->revisao]);
            });
        } catch (AcaoRecusada $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], $e->status);
        }
    }

    public function copias(): JsonResponse
    {
        return response()->json(['ok' => true, 'copias' => Copia::query()->select(['id', 'versao', 'motivo', 'criado_em'])->orderByDesc('id')->limit(self::MAX_COPIAS)->get()
            ->map(fn (Copia $c): array => ['id' => $c->id, 'motivo' => $c->motivo, 'criado_em' => $c->criado_em?->toIso8601String()])->all()]);
    }

    public function copia(int $copia): JsonResponse
    {
        $registro = Copia::query()->find($copia) ?? abort(404);
        $this->audit->record('bonificacoes.copia.baixada', $registro);

        return response()->json(['ok' => true, 'estado' => $registro->estado]);
    }

    public function guardarCopia(Request $request): JsonResponse
    {
        try {
            $estado = $this->conferir($request);
        } catch (AcaoRecusada $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], $e->status);
        }
        $motivo = $request->input('motivo');

        $copia = Transaction::run(function () use ($request, $estado, $motivo): Copia {
            $copia = Copia::query()->create([
                'estado' => $estado,
                'versao' => max(0, $request->integer('versao')),
                'motivo' => is_string($motivo) && preg_match('/^[a-z-]{1,32}$/', $motivo) === 1 ? $motivo : 'auto',
                'criado_em' => now(),
            ]);
            $corte = Copia::query()->orderByDesc('id')->skip(self::MAX_COPIAS)->value('id');
            if ($corte !== null) {
                Copia::query()->where('id', '<=', $corte)->delete();
            }
            $this->audit->record('bonificacoes.copia.criada', $copia, null, ['motivo' => $copia->motivo]);

            return $copia;
        });

        return response()->json(['ok' => true, 'id' => $copia->id]);
    }

    /**
     * O estado como a tela mandou. Lê o corpo bruto em vez de input(): em PHP, {} e [] viram a mesma lista vazia, e
     * o middleware corta espaços e troca texto vazio por nulo. Qualquer um dos dois estragaria o dado na volta.
     */
    private function conferir(Request $request): stdClass
    {
        if (strlen($request->getContent()) > self::MAX_BYTES) {
            throw new AcaoRecusada('Os dados passaram do tamanho permitido.', 413);
        }
        $corpo = json_decode($request->getContent());
        $estado = $corpo instanceof stdClass ? ($corpo->estado ?? null) : null;
        if (! $estado instanceof stdClass || ! ($estado->cadastro ?? null) instanceof stdClass || ! is_array($estado->meses ?? null)) {
            throw new AcaoRecusada('Dados inválidos.');
        }

        return $estado;
    }
}

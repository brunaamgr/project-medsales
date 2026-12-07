<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Models\ModeloProtocolo;
use App\Modules\Operacao\Legado\AcaoRecusada;

/**
 * Configurações > Protocolos (AC03a, ADR 0013): os modelos de protocolo da clínica, que o
 * lib/dados/modelos.ts do legado gravava em nutri_modelos_protocolo. O validarProtocolo da tela vale
 * aqui também, e cada item é guardado sempre no mesmo formato (ItemModelo do legado).
 */
final readonly class Protocolos
{
    use LeDados;

    public const MSG_SUMIU = 'Este protocolo não existe mais.';

    private const CATEGORIAS = ['dieta', 'suplemento', 'medicacao', 'treino', 'hidratacao', 'sono', 'habito'];

    private const FREQUENCIAS = ['diaria', 'semanal', 'mensal'];

    private const MAX_ITENS = 100;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return list<array{id: string, nome: string, itens: mixed}>
     */
    public function protocolosListar(array $dados): array
    {
        return ModeloProtocolo::query()->orderBy('nome')->get()
            ->map(fn (ModeloProtocolo $m): array => ['id' => $m->id, 'nome' => $m->nome, 'itens' => $m->itens])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function protocolosCriar(array $dados): array
    {
        [$nome, $itens] = $this->protocoloValido($dados);
        $modelo = ModeloProtocolo::query()->create(['nome' => $nome, 'itens' => $itens]);
        $this->audit->record('acompanhamento.protocolo.criado', $modelo);

        return ['id' => $modelo->id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function protocolosAtualizar(array $dados): array
    {
        [$nome, $itens] = $this->protocoloValido($dados);
        $modelo = ModeloProtocolo::query()->whereKey($this->texto($dados, 'id'))->lockForUpdate()->first() ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        $modelo->update(['nome' => $nome, 'itens' => $itens]);
        $this->audit->record('acompanhamento.protocolo.atualizado', $modelo);

        return ['id' => $modelo->id];
    }

    /**
     * Apaga o modelo. Os protocolos das pacientes não mudam: o plano guarda cópia dos itens.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function protocolosApagar(array $dados): array
    {
        $modelo = ModeloProtocolo::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada(self::MSG_SUMIU, 404);
        $this->audit->record('acompanhamento.protocolo.apagado', $modelo, ['nome' => $modelo->nome]);
        $modelo->delete();

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{0: string, 1: list<array<string, mixed>>}
     */
    private function protocoloValido(array $dados): array
    {
        $nome = $this->nomeLimpo($this->texto($dados, 'nome'));
        if (mb_strlen($nome) < 2) {
            throw new AcaoRecusada('Dê um nome ao protocolo.');
        }
        if (mb_strlen($nome) > 80) {
            throw new AcaoRecusada('Nome muito longo (até 80 letras).');
        }

        $itens = $this->lista($dados, 'itens', self::MAX_ITENS);
        if ($itens === []) {
            throw new AcaoRecusada('Inclua pelo menos um item no protocolo.');
        }

        return [$nome, array_map(fn (mixed $item): array => $this->itemValido($item), $itens)];
    }

    /** @return array<string, mixed> */
    private function itemValido(mixed $item): array
    {
        if (! is_array($item)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        // O Laravel já tira os espaços e troca texto vazio por null (TrimStrings/ConvertEmptyStringsToNull).
        $titulo = $this->textoDoItem($item, 'titulo');
        if ($titulo === '') {
            throw new AcaoRecusada('Escreva a conduta (a primeira linha é o nome).');
        }
        $detalhe = $item['detalhe'] ?? null;
        if ($detalhe !== null && ! is_string($detalhe)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $detalhe = $detalhe === null || trim($detalhe) === '' ? null : trim($detalhe);
        $categoria = $item['categoria'] ?? null;
        if ($categoria !== null && ! in_array($categoria, self::CATEGORIAS, true)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $frequencia = $item['frequencia'] ?? null;
        if (! in_array($frequencia, self::FREQUENCIAS, true)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $vezes = $item['vezes_semana'] ?? null;
        if (! is_int($vezes) || $vezes < 1 || $vezes > 7) {
            throw new AcaoRecusada('Escolha de 1 a 7 vezes por semana.');
        }
        $duracao = $this->textoDoItem($item, 'duracao');
        $horario = $item['horario'] ?? null;
        if ($horario !== null && (! is_string($horario) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $horario) !== 1)) {
            throw new AcaoRecusada('Horário inválido.');
        }
        if (mb_strlen($titulo) > 500 || ($detalhe !== null && mb_strlen($detalhe) > 5000)) {
            throw new AcaoRecusada('Texto muito longo.');
        }

        return [
            'categoria' => $categoria,
            'titulo' => $titulo,
            'detalhe' => $detalhe,
            'frequencia' => $frequencia,
            'vezes_semana' => $vezes,
            // O legado guarda até 80 letras e cai em "Tempo indeterminado" quando vem vazio (duracaoValida).
            'duracao' => mb_substr($duracao, 0, 80) ?: 'Tempo indeterminado',
            'horario' => $horario,
        ];
    }

    /** @param array<mixed> $item */
    private function textoDoItem(array $item, string $campo): string
    {
        $valor = $item[$campo] ?? null;

        return is_string($valor) ? trim($valor) : ($valor === null ? '' : throw new AcaoRecusada('Pedido inválido'));
    }
}

<?php

namespace App\Modules\Operacao\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\Exame;

/** Ações de Exames e Histórico Laboratório (MC06). Mesmas regras do operacao.js de produção. */
final readonly class Exames
{
    use Dados;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function laboratorio(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? '';
        $exame = Exame::query()->create([
            'paciente_codigo' => $this->codigoDaPaciente($dados['idPaciente'] ?? null, $nome),
            'paciente' => $nome,
            'data_entrega' => $this->data($dados, 'dataEntrega') ?? $this->hoje(),
            'data_retirada' => $this->data($dados, 'dataRetirada'),
            'local' => $this->texto($dados, 'local'),
            'exame' => $this->texto($dados, 'exame'),
            'tipo_atendimento' => $this->texto($dados, 'tipoAtendimento', 120),
            'situacao' => $this->texto($dados, 'situacao', 40) ?? 'Enviado',
            'operador' => $this->operador(),
        ]);
        $this->audit->record('operacao.exame.enviado', $exame);

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarLaboratorios(array $dados): array
    {
        $lista = Exame::query()->orderByRaw('data_entrega is null')->orderByDesc('data_entrega')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (Exame $e): array => [
                'linha' => $e->public_id,
                'dataEntrega' => $e->data_entrega ?? '',
                'dataRetirada' => $e->data_retirada ?? '',
                'local' => $e->local ?? '',
                'nome' => $e->paciente ?? '',
                'exame' => $e->exame ?? '',
                'tipoAtendimento' => $e->tipo_atendimento ?? '',
                'situacao' => $e->situacao ?? '',
            ])->all();

        return ['laboratorios' => $lista, 'total' => count($lista)];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarLaboratorio(array $dados): array
    {
        $exame = $this->exame($dados);
        $campos = [
            'dataEntrega' => fn () => ['data_entrega' => $this->data($dados, 'dataEntrega')],
            'dataRetirada' => fn () => ['data_retirada' => $this->data($dados, 'dataRetirada')],
            'local' => fn () => ['local' => $this->texto($dados, 'local')],
            'nome' => fn () => ['paciente' => $this->texto($dados, 'nome')],
            'exame' => fn () => ['exame' => $this->texto($dados, 'exame')],
            'tipoAtendimento' => fn () => ['tipo_atendimento' => $this->texto($dados, 'tipoAtendimento', 120)],
            'situacao' => fn () => ['situacao' => $this->texto($dados, 'situacao', 40)],
        ];
        $mudancas = [];
        foreach ($campos as $campo => $ler) {
            if (array_key_exists($campo, $dados)) {
                $mudancas = $ler() + $mudancas;
            }
        }
        if ($mudancas === []) {
            throw new AcaoRecusada('nenhum campo pra atualizar');
        }
        $exame->update($mudancas);
        $this->audit->record('operacao.exame.atualizado', $exame, after: ['campos' => array_keys($mudancas)]);

        return ['ok' => true, 'linha' => $exame->public_id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerLaboratorio(array $dados): array
    {
        $exame = $this->exame($dados);
        $exame->delete();
        $this->audit->record('operacao.exame.removido', $exame);

        return ['ok' => true, 'linha' => $exame->public_id];
    }

    /** @param array<string, mixed> $dados */
    private function exame(array $dados): Exame
    {
        $linha = $this->texto($dados, 'linha', 26) ?? throw new AcaoRecusada('campo "linha" obrigatório');

        return Exame::query()->where('public_id', $linha)->first() ?? throw new AcaoRecusada('nenhuma linha atualizada (id não encontrado)');
    }
}

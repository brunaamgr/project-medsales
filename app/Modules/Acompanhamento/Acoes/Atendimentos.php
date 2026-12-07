<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\Agendamento;
use App\Modules\Acompanhamento\Models\Anamnese;
use App\Modules\Acompanhamento\Models\AnamneseVersao;
use App\Modules\Acompanhamento\Models\Anotacao;
use App\Modules\Acompanhamento\Models\AtendAnamnese;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\AtendimentoTipoAcomp;
use App\Modules\Acompanhamento\Models\FormularioPaciente;
use App\Modules\Acompanhamento\Models\FormularioVersao;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\Queixa;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Acompanhamento\Models\TipoAtendimento;
use App\Modules\Operacao\Legado\AcaoRecusada;
use DateTimeInterface;
use Illuminate\Support\Facades\Auth;

/**
 * Novo atendimento de paciente já cadastrada (AC02b, ADR 0013): as leituras e as gravações que o
 * lib/dados/novo-atendimento.ts, o anamnese.ts e o plano.ts do legado faziam no Supabase. Decisão do
 * card: a gravação é uma transação só (o Despachante já envolve a ação), então tudo é conferido antes
 * de gravar e a recusa volta como `falha` (etapa + mensagem do legado) sem nada gravado. As travas do
 * banco do legado viram regras aqui: períodos da mesma paciente sem sobreposição (com a paciente
 * travada), consulta com início = fim, modalidade tirada do tipo de atendimento e fotos iguais à
 * versão publicada atual.
 */
final readonly class Atendimentos
{
    use DadosDaFicha, LeDados, SincronizaPlano;

    public const MSG_SOBREPOSTO = 'Este período encosta em outro atendimento da paciente. Escolha outras datas.';

    public const MSG_VERSAO_SUMIU = 'A versão escolhida não está mais disponível. Recarregue a página.';

    public const MSG_SEM_PACIENTE = 'Faltam os dados da paciente.';

    public const MSG_PACIENTE_SUMIU = 'Esta paciente não existe mais. Recarregue a página.';

    public const LIMITE_QUEIXA = 500;

    public const LIMITE_UNIDADE = 20;

    public const LIMITE_OBSERVACAO = 5000;

    public const LIMITE_PROFISSIONAL = 120;

    public const LIMITE_DESCRICAO = 500;

    public const LIMITE_DURACAO = 80;

    public function __construct(private AuditLogger $audit) {}

    // ---------- leituras ----------

    /**
     * O que a página do novo atendimento traz pronto: a ficha, os itens ativos do plano, os tipos de
     * acompanhamento, as respostas das anamneses e as queixas ativas (a escolha do atendimento de
     * origem fica na tela, como no legado).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>|null
     */
    public function novoAtendimentoBase(array $dados): ?array
    {
        $paciente = Paciente::query()->find($this->texto($dados, 'id'));
        if ($paciente === null) {
            return null;
        }
        $id = $paciente->id;

        return [
            ...$this->dadosFicha($paciente),
            'itens' => PlanoItem::query()->where('paciente_id', $id)->where('ativo', true)->orderBy('id')->get()->map(fn (PlanoItem $i): array => [
                'id' => $i->id, 'acompanhamento_id' => $i->acompanhamento_id, 'tipo' => $i->tipo, 'aba_id' => $i->aba_id,
                'categoria' => $i->categoria, 'titulo' => $i->titulo, 'detalhe' => $i->detalhe, 'frequencia' => $i->frequencia,
                'vezes_semana' => $i->vezes_semana, 'horario' => $this->hora($i->horario), 'ativo' => (bool) $i->ativo,
                'ordem' => $i->ordem, 'duracao' => $i->duracao,
            ])->all(),
            'tipos' => AtendimentoTipoAcomp::query()->where('paciente_id', $id)->orderBy('acompanhamento_id')->orderBy('tipo_id')->get()
                ->map(fn (AtendimentoTipoAcomp $t): array => ['acompanhamento_id' => $t->acompanhamento_id, 'tipo_id' => $t->tipo_id])->all(),
            'anamneses' => AtendAnamnese::query()->where('paciente_id', $id)->orderBy('acompanhamento_id')->get()
                ->map(fn (AtendAnamnese $a): array => ['acompanhamento_id' => $a->acompanhamento_id, 'respostas' => $this->objeto($a->respostas)])->all(),
            'queixas' => Queixa::query()->where('paciente_id', $id)->where('ativa', true)->orderBy('id')->get()
                ->map(fn (Queixa $q): array => ['id' => $q->id, 'texto' => $q->texto, 'criada_em' => $q->criada_em->toIso8601String()])->all(),
        ];
    }

    /**
     * Última versão publicada de uma anamnese ou de um formulário da paciente. null: não há.
     *
     * @param  array<string, mixed>  $dados
     * @return array{versaoId: string, numero: int, form: mixed}|null
     */
    public function anamneseVersaoPublicada(array $dados): ?array
    {
        $especie = $this->texto($dados, 'especie');
        if (! in_array($especie, ['anamnese', 'formulario'], true)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $v = $this->ultimaPublicada($especie, $this->texto($dados, 'modelo_id'));

        return $v === null ? null : ['versaoId' => $v->id, 'numero' => $v->numero, 'form' => $v->form];
    }

    // ---------- gravação ----------

    /**
     * Cria o atendimento com tudo o que a página juntou. Devolve `progresso` (tudo feito) ou, se algo
     * não passa, `falha` com a etapa e a mensagem do legado, sem nada gravado.
     *
     * @param  array<string, mixed>  $dados
     * @return array{progresso: array<string, mixed>, falha?: array{etapa: string, mensagem: string}}
     */
    public function novoAtendimentoExecutar(array $dados): array
    {
        $v = $dados['valores'] ?? null;
        if (! is_array($v)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        /** @var array<string, mixed> $v */
        $pacienteId = $this->texto($dados, 'paciente_id');
        // A paciente nova continua sendo cadastrada pela tela de cadastro (AC02a).
        if ($pacienteId === '') {
            return $this->falha('paciente', self::MSG_SEM_PACIENTE);
        }
        $paciente = Paciente::query()->whereKey($pacienteId)->lockForUpdate()->first();
        if ($paciente === null) {
            return $this->falha('paciente', self::MSG_PACIENTE_SUMIU);
        }

        // Atendimento: tipo, modalidade (do tipo), período e sobreposição.
        $tipo = TipoAtendimento::query()->find($this->texto($v, 'tipoAtendimentoId'));
        if ($tipo === null) {
            return $this->falha('atendimento', 'Escolha o tipo de atendimento.');
        }
        $modalidade = $tipo->duracao === 'um_dia' ? 'consulta' : 'acompanhamento';
        $inicio = $this->texto($v, 'inicio');
        $fim = $this->texto($v, 'fim');
        if (! $this->dataValida($inicio) || ! $this->dataValida($fim)) {
            return $this->falha('atendimento', $modalidade === 'consulta' ? 'Informe a data da consulta.' : 'Informe a data de início.');
        }
        if ($modalidade === 'consulta' && $inicio !== $fim) {
            return $this->falha('atendimento', 'A consulta é num dia só.');
        }
        if ($modalidade === 'acompanhamento' && $fim <= $inicio) {
            return $this->falha('atendimento', 'O término deve ser depois do início.');
        }
        $encosta = Acompanhamento::query()->where('paciente_id', $paciente->id)->where('status', '!=', 'encerrado')
            ->whereDate('inicio', '<=', $fim)->whereDate('fim', '>=', $inicio)->exists();
        if ($encosta) {
            return $this->falha('atendimento', self::MSG_SOBREPOSTO);
        }

        // Fotos: a anamnese e o formulário têm de estar na versão publicada atual.
        $anamnese = $this->ultimaPublicada('anamnese', $this->texto($v, 'anamneseId'));
        if ($anamnese === null || $anamnese->id !== $this->texto($v, 'anamneseVersaoId')) {
            return $this->falha('fotos', self::MSG_VERSAO_SUMIU);
        }
        $formularioId = $v['formularioId'] ?? null;
        $formulario = null;
        if ($formularioId !== null) {
            $formulario = is_string($formularioId) ? $this->ultimaPublicada('formulario', $formularioId) : null;
            if ($formulario === null || $formulario->id !== $this->texto($v, 'formularioVersaoId')) {
                return $this->falha('fotos', self::MSG_VERSAO_SUMIU);
            }
        }

        $respostas = $v['respostas'] ?? [];
        if (! is_array($respostas) || ($respostas !== [] && array_is_list($respostas)) || strlen((string) json_encode($respostas)) > 200_000) {
            return $this->falha('anamnese', 'Confira as respostas marcadas.');
        }

        // Plano, tipos, próximas consultas, queixas e observação: conferidos antes de gravar.
        $abasDoForm = $formulario === null ? [] : $this->abasDo($formulario->form);
        $plano = $this->planoValido($this->lista($v, 'plano', 300), array_column($abasDoForm, 'id'));
        if (is_string($plano)) {
            return $this->falha('plano', $plano);
        }
        $tipos = $modalidade === 'consulta' ? [] : array_values(array_unique($this->ids($v, 'tiposAcomp')));
        if (count($tipos) !== TipoAcompanhamento::query()->whereIn('id', $tipos)->count()) {
            return $this->falha('tipos', 'Não consegui guardar os tipos de acompanhamento. Tente de novo.');
        }
        $agendamentos = $this->agendamentosValidos($this->lista($v, 'agendamentos', 100));
        if (is_string($agendamentos)) {
            return $this->falha('agendamentos', $agendamentos);
        }
        $queixas = $this->queixasValidas($this->lista($v, 'queixas', 100));
        if (is_string($queixas)) {
            return $this->falha('queixas', $queixas);
        }
        $observacao = null;
        if (is_array($v['observacao'] ?? null)) {
            /** @var array<string, mixed> $o */
            $o = $v['observacao'];
            $observacao = trim($this->texto($o, 'texto'));
            if (mb_strlen($observacao) > self::LIMITE_OBSERVACAO) {
                return $this->falha('anotacao', 'Use até '.self::LIMITE_OBSERVACAO.' letras.');
            }
        }

        // Tudo conferido: grava.
        $quem = $this->quem();
        $atend = Acompanhamento::query()->create([
            'paciente_id' => $paciente->id, 'inicio' => $inicio, 'fim' => $fim, 'status' => 'ativo',
            'modalidade' => $modalidade, 'tipo_atendimento_id' => $tipo->id,
        ]);
        $base = ['paciente_id' => $paciente->id, 'acompanhamento_id' => $atend->id];

        AtendAnamnese::query()->create([...$base, 'versao_id' => $anamnese->id, 'form' => $anamnese->form, 'respostas' => $respostas, 'atualizado_em' => now(), 'atualizado_por' => $quem]);
        if ($formulario !== null) {
            AtendFormulario::query()->create([...$base, 'versao_id' => $formulario->id, 'form' => $formulario->form, 'desde' => $inicio]);
        }

        foreach ($plano as $ordem => $item) {
            PlanoItem::query()->create([...$base, ...$item, 'ativo' => true, 'ordem' => $ordem]);
        }
        $this->sincronizarAbas($base, $abasDoForm);
        $this->sincronizarRotinasDoFormulario($base, $formulario === null ? [] : $this->rotinasDo($formulario->form));

        foreach ($tipos as $tipoId) {
            AtendimentoTipoAcomp::query()->create([...$base, 'tipo_id' => $tipoId]);
        }
        foreach ($agendamentos as $ordem => $a) {
            Agendamento::query()->create([...$base, ...$a, 'feito' => false, 'ordem' => $ordem]);
        }
        foreach ($queixas as $q) {
            Queixa::query()->create(['paciente_id' => $paciente->id, ...$q, 'ativa' => true]);
        }
        if ($observacao !== null && $observacao !== '') {
            Anotacao::query()->create(['paciente_id' => $paciente->id, 'texto' => $observacao, 'autora' => $quem]);
        }

        // Auditoria sem conteúdo clínico: só o que foi criado e quantos itens.
        $this->audit->record('acompanhamento.atendimento.criado', $atend, null, [
            'modalidade' => $modalidade, 'inicio' => $inicio, 'fim' => $fim, 'plano' => count($plano),
            'tipos' => count($tipos), 'agendamentos' => count($agendamentos), 'queixas' => count($queixas),
        ]);

        return ['progresso' => [
            'acompanhamentoId' => $atend->id, 'fotos' => true, 'anamnese' => true, 'plano' => true, 'tipos' => true,
            'agendamentos' => true, 'queixas' => true, 'anotacao' => true,
        ]];
    }

    // ---------- conferência ----------

    /**
     * Itens do plano como a tela conferiu (validarNovoAtendimento): rotinas e abas do formulário.
     *
     * @param  list<mixed>  $itens
     * @param  list<string>  $abasDoForm
     * @return list<array<string, mixed>>|string
     */
    private function planoValido(array $itens, array $abasDoForm): array|string
    {
        $linhas = [];
        $abasVistas = [];
        foreach ($itens as $i) {
            if (! is_array($i)) {
                throw new AcaoRecusada('Pedido inválido');
            }
            /** @var array<string, mixed> $i */
            $frequencia = $this->texto($i, 'frequencia');
            $duracao = trim($this->texto($i, 'duracao'));
            if (! in_array($frequencia, self::FREQUENCIAS, true)) {
                throw new AcaoRecusada('Pedido inválido');
            }
            if (mb_strlen($duracao) > self::LIMITE_DURACAO) {
                return 'Use até '.self::LIMITE_DURACAO.' letras.';
            }
            $duracao = $duracao === '' ? self::DURACAO_PADRAO : $duracao;
            if ($this->texto($i, 'tipo') === 'aba') {
                $aba = $this->texto($i, 'abaId');
                if (! in_array($aba, $abasDoForm, true) || in_array($aba, $abasVistas, true)) {
                    continue;
                }
                $abasVistas[] = $aba;
                $linhas[] = ['tipo' => 'aba', 'aba_id' => $aba, 'categoria' => null, 'titulo' => null, 'detalhe' => null, 'frequencia' => $frequencia, 'vezes_semana' => null, 'horario' => null, 'duracao' => $duracao];

                continue;
            }
            if ($this->texto($i, 'tipo') !== 'rotina') {
                throw new AcaoRecusada('Pedido inválido');
            }
            $titulo = trim($this->texto($i, 'titulo'));
            $detalhe = trim($this->texto($i, 'detalhe'));
            $categoria = $this->texto($i, 'categoria');
            if ($titulo === '') {
                return 'Dê um nome.';
            }
            if (! in_array($categoria, self::CATEGORIAS, true) || mb_strlen($titulo) > 1000 || mb_strlen($detalhe) > 2000) {
                throw new AcaoRecusada('Pedido inválido');
            }
            $vezes = $i['vezesSemana'] ?? null;
            if ($frequencia === 'semanal' && ! (is_int($vezes) && $vezes >= 1 && $vezes <= 7)) {
                return 'Escolha de 1 a 7 vezes na semana.';
            }
            $horario = $i['horario'] ?? null;
            if ($horario !== null && (! is_string($horario) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $horario) !== 1)) {
                $horario = null;
            }
            $linhas[] = [
                'tipo' => 'rotina', 'aba_id' => null, 'categoria' => $categoria, 'titulo' => $titulo, 'detalhe' => $detalhe === '' ? null : $detalhe,
                'frequencia' => $frequencia, 'vezes_semana' => $frequencia === 'semanal' ? $vezes : null, 'horario' => $horario, 'duracao' => $duracao,
            ];
        }

        // Rotinas primeiro, depois as abas (a ordem da tela).
        return [...array_filter($linhas, fn (array $l): bool => $l['tipo'] === 'rotina'), ...array_filter($linhas, fn (array $l): bool => $l['tipo'] === 'aba')];
    }

    /**
     * Mesmas regras do validarAgendamento do legado (linha toda vazia é ignorada).
     *
     * @param  list<mixed>  $itens
     * @return list<array<string, mixed>>|string
     */
    private function agendamentosValidos(array $itens): array|string
    {
        $validos = [];
        foreach ($itens as $a) {
            if (! is_array($a)) {
                throw new AcaoRecusada('Pedido inválido');
            }
            /** @var array<string, mixed> $a */
            $tipo = $this->texto($a, 'tipo');
            if (! in_array($tipo, ['consulta', 'tecnologia'], true)) {
                throw new AcaoRecusada('Pedido inválido');
            }
            $profissional = trim($this->texto($a, 'profissional'));
            $descricao = trim($this->texto($a, 'descricao'));
            $data = trim($this->texto($a, 'data_prevista'));
            if ($profissional === '' && $descricao === '' && $data === '') {
                continue;
            }
            if ($tipo === 'consulta' && $profissional === '') {
                return 'Diga com quem é a consulta.';
            }
            if ($tipo === 'tecnologia' && $descricao === '') {
                return 'Diga qual é a tecnologia.';
            }
            if (mb_strlen($profissional) > self::LIMITE_PROFISSIONAL) {
                return 'Use até '.self::LIMITE_PROFISSIONAL.' letras.';
            }
            if (mb_strlen($descricao) > self::LIMITE_DESCRICAO) {
                return 'Use até '.self::LIMITE_DESCRICAO.' letras.';
            }
            if ($data !== '' && ! $this->dataValida($data)) {
                return 'Data inválida.';
            }
            $validos[] = ['tipo' => $tipo, 'profissional' => $profissional === '' ? null : $profissional, 'descricao' => $descricao === '' ? null : $descricao, 'data_prevista' => $data === '' ? null : $data];
        }

        return $validos;
    }

    /**
     * @param  list<mixed>  $itens
     * @return list<array<string, mixed>>|string
     */
    private function queixasValidas(array $itens): array|string
    {
        $validas = [];
        foreach ($itens as $q) {
            if (! is_array($q)) {
                throw new AcaoRecusada('Pedido inválido');
            }
            /** @var array<string, mixed> $q */
            $texto = trim($this->texto($q, 'texto'));
            if ($texto === '') {
                continue;
            }
            if (mb_strlen($texto) > self::LIMITE_QUEIXA) {
                return 'Use até '.self::LIMITE_QUEIXA.' letras.';
            }
            $medida = $this->texto($q, 'medida') === 'numero' ? 'numero' : 'intensidade';
            $unidade = null;
            if ($medida === 'numero') {
                $unidade = trim($this->texto($q, 'unidade'));
                if ($unidade === '') {
                    return 'Escreva a unidade (ex.: kg).';
                }
                if (mb_strlen($unidade) > self::LIMITE_UNIDADE) {
                    return 'Use até '.self::LIMITE_UNIDADE.' letras.';
                }
            }
            $validas[] = ['texto' => $texto, 'medida' => $medida, 'unidade' => $unidade];
        }

        return $validas;
    }

    // ---------- apoio ----------

    private function ultimaPublicada(string $especie, string $modeloId): AnamneseVersao|FormularioVersao|null
    {
        if ($especie === 'anamnese') {
            if (! Anamnese::query()->whereKey($modeloId)->where('uso', 'anamnese')->exists()) {
                return null;
            }

            return AnamneseVersao::query()->where('anamnese_id', $modeloId)->where('rascunho', false)->orderByDesc('numero')->first();
        }
        if (! FormularioPaciente::query()->whereKey($modeloId)->exists()) {
            return null;
        }

        return FormularioVersao::query()->where('formulario_id', $modeloId)->where('rascunho', false)->orderByDesc('numero')->first();
    }

    /** @return array{progresso: array<string, mixed>, falha: array{etapa: string, mensagem: string}} */
    private function falha(string $etapa, string $mensagem): array
    {
        return ['progresso' => [], 'falha' => ['etapa' => $etapa, 'mensagem' => $mensagem]];
    }

    private function dataValida(string $s): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** Quem está usando o painel (autora da observação e de quem respondeu a anamnese). */
    private function quem(): ?string
    {
        $nome = trim((string) Auth::user()?->name);

        return $nome === '' ? null : mb_substr($nome, 0, 120);
    }

    private function hora(mixed $valor): ?string
    {
        return $valor instanceof DateTimeInterface ? $valor->format('H:i') : (is_string($valor) && $valor !== '' ? substr($valor, 0, 5) : null);
    }

    /** @return array<string, mixed>|object */
    private function objeto(mixed $x): array|object
    {
        return is_array($x) && $x !== [] && ! array_is_list($x) ? $x : (object) [];
    }
}

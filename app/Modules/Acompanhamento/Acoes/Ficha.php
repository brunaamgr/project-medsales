<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Models\Acompanhamento;
use App\Modules\Acompanhamento\Models\AtendAnamnese;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\AtendimentoTipoAcomp;
use App\Modules\Acompanhamento\Models\Consulta;
use App\Modules\Acompanhamento\Models\Convite;
use App\Modules\Acompanhamento\Models\FormularioPaciente;
use App\Modules\Acompanhamento\Models\FormularioVersao;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Acompanhamento\Models\PlanoItem;
use App\Modules\Acompanhamento\Models\Queixa;
use App\Modules\Acompanhamento\Models\RespostaAba;
use App\Modules\Acompanhamento\Models\TipoAcompanhamento;
use App\Modules\Acompanhamento\Models\TipoAtendimento;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\Operacao\Models\Legado\Consulta as AgendaOperacao;
use App\Modules\Operacao\Models\Legado\Paciente as CadastroOperacao;
use Carbon\CarbonImmutable;

/**
 * Ficha da paciente (AC04a, ADR 0013): as leituras e as gravações que a página da ficha do legado
 * (app/painel/pacientes/[id]) fazia no Supabase pelo paciente.ts, anamnese.ts, queixas.ts,
 * respostas-abas.ts e agendar.ts. As travas do banco do legado viram regras aqui: atendimentos da
 * mesma paciente sem sobreposição (com a paciente travada), consulta com início = fim, transformar
 * só para a frente e convite com um aberto por paciente. As mensagens são as de produção.
 */
final readonly class Ficha
{
    use DadosDaFicha, LeDados, SincronizaPlano;

    public const MSG_SOBREPOSTO = 'Este período encosta em outro atendimento da paciente. Escolha outras datas.';

    public const MSG_INICIO_ANTES_CONSULTA = 'O início não pode ser antes da data da consulta.';

    public const MSG_INICIO_FUTURO = 'O início fica entre a data da consulta e hoje. Com início no futuro, a paciente fica sem o app até lá.';

    public const MSG_NAO_E_CONSULTA = 'Este atendimento não é mais uma consulta. Recarregue a página.';

    public const MSG_MUDOU = 'Este atendimento mudou em outra aba. Recarregue a página.';

    public const MSG_ATEND_SUMIU = 'Este atendimento não existe mais. Recarregue a página.';

    public const MSG_FORMULARIO_MUDOU = 'O formulário mudou, confira de novo.';

    public const MSG_FORMULARIO_SEM_VERSAO = 'Este formulário não tem versão publicada. Publique em Configurações › Formulários da paciente.';

    public const MSG_CONVITE = 'Não consegui gerar o link de acesso. Tente de novo.';

    /** O convite vale 14 dias (o padrão da nutri_convites do legado). */
    public const DIAS_CONVITE = 14;

    public function __construct(private AuditLogger $audit) {}

    // ---------- leituras ----------

    /**
     * A ficha (carregarFicha do legado). null: a paciente não existe ou é de outro cliente.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>|null
     */
    public function fichaCarregar(array $dados): ?array
    {
        $paciente = Paciente::query()->find($this->texto($dados, 'id'));

        return $paciente === null ? null : $this->dadosFicha($paciente);
    }

    /**
     * Principais queixas (carregarQueixas do legado). A evolução por consulta chega com a Nova consulta (AC05).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function fichaQueixas(array $dados): array
    {
        $paciente = $this->paciente($this->texto($dados, 'paciente_id'));

        return [
            'queixas' => Queixa::query()->where('paciente_id', $paciente->id)->orderBy('id')->get()->map(fn (Queixa $q): array => [
                'id' => $q->id, 'texto' => $q->texto, 'ativa' => (bool) $q->ativa, 'criada_em' => $this->instanteIso($q->criada_em),
                'medida' => $q->medida, 'unidade' => $q->unidade, 'inicial' => $q->inicial, 'inicial_em' => $this->diaIso($q->inicial_em),
            ])->values()->all(),
            'evolucao' => [],
            'consultas' => Consulta::query()->where('paciente_id', $paciente->id)->orderBy('id')->get()
                ->map(fn (Consulta $c): array => ['id' => $c->id, 'data' => $c->data->format('Y-m-d')])->values()->all(),
        ];
    }

    /**
     * O atendimento mostra as Principais queixas? Decide a anamnese dele (desligadas só com `queixas: false`).
     * Sem atendimento ou sem anamnese: sim (queixasNoAtendimento do legado).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ligadas: bool}
     */
    public function fichaQueixasLigadas(array $dados): array
    {
        $id = $this->texto($dados, 'acompanhamento_id');
        $anamnese = $id === '' ? null : AtendAnamnese::query()->find($id);

        return ['ligadas' => $anamnese === null || ($anamnese->form['queixas'] ?? null) !== false];
    }

    /**
     * Respostas da paciente nas abas do formulário, de todos os atendimentos (carregarRespostasEquipe
     * do legado). Só o formulário da paciente: nunca a anamnese da doutora.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function fichaRespostas(array $dados): array
    {
        $paciente = $this->paciente($this->texto($dados, 'paciente_id'));
        $id = $paciente->id;

        return [
            'fotos' => AtendFormulario::query()->where('paciente_id', $id)->orderBy('id')->get()->map(fn (AtendFormulario $f): array => [
                'id' => $f->id, 'acompanhamento_id' => $f->acompanhamento_id, 'versao_id' => $f->versao_id, 'form' => $f->form,
                'desde' => $f->desde->format('Y-m-d'), 'ate' => $this->diaIso($f->ate),
            ])->values()->all(),
            'respostas' => RespostaAba::query()->where('paciente_id', $id)->orderBy('atend_formulario_id')->orderBy('aba_id')->orderBy('periodo')->get()
                ->map(fn (RespostaAba $r): array => [
                    'atend_formulario_id' => $r->atend_formulario_id, 'aba_id' => $r->aba_id, 'periodo' => $this->diaIso($r->periodo),
                    'registro' => $r->registro, 'respostas' => $r->respostas,
                ])->values()->all(),
            'versoes' => FormularioVersao::query()->where('rascunho', false)->orderBy('id')->get(['id', 'formulario_id', 'numero'])
                ->map(fn (FormularioVersao $v): array => ['id' => $v->id, 'formulario_id' => $v->formulario_id, 'numero' => $v->numero])->values()->all(),
            'formularios' => FormularioPaciente::query()->orderBy('id')->get(['id', 'nome'])
                ->map(fn (FormularioPaciente $f): array => ['id' => $f->id, 'nome' => $f->nome])->values()->all(),
            'plano' => PlanoItem::query()->where('paciente_id', $id)->where('tipo', 'aba')->orderBy('id')->get()
                ->map(fn (PlanoItem $i): array => ['acompanhamento_id' => $i->acompanhamento_id, 'aba_id' => $i->aba_id, 'frequencia' => $i->frequencia])->values()->all(),
        ];
    }

    /**
     * Agenda da paciente na Operação (carregarHorariosDaPaciente do legado): as linhas com o P#### do
     * cadastro dela e as sem código com o mesmo nome. Nome e e-mail vêm da ficha, não da tela.
     *
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    public function fichaHorarios(array $dados): array
    {
        $paciente = $this->paciente($this->texto($dados, 'paciente_id'));
        $nome = $this->chaveDeItem($paciente->nome);
        $codigo = $this->codigoDoCadastro($nome, mb_strtolower(trim($paciente->email)));

        $linha = fn (AgendaOperacao $c): array => [
            'id' => $c->public_id, 'data_consulta' => $c->data_consulta, 'horario' => $c->horario, 'horario_fim' => $c->horario_fim,
            'paciente' => $c->paciente, 'paciente_codigo' => $c->paciente_codigo, 'status' => $c->status,
            'tipo_atendimento' => $c->tipo_atendimento, 'tipo_consulta' => $c->tipo_consulta,
        ];
        $comCodigo = $codigo === null ? collect() : AgendaOperacao::query()->where('paciente_codigo', $codigo)->orderBy('data_consulta')->orderBy('id')->get();
        // Linhas sem código: só as com o mesmo nome saem daqui (as de outras pacientes não vão para a tela).
        $semCodigo = AgendaOperacao::query()->whereNull('paciente_codigo')->orderBy('data_consulta')->orderBy('id')->get()
            ->filter(fn (AgendaOperacao $c): bool => $nome !== '' && $this->chaveDeItem((string) $c->paciente) === $nome);

        return $comCodigo->concat($semCodigo)->map($linha)->values()->all();
    }

    /**
     * Formulário da paciente em uso no atendimento (carregarFormularioAtual). null: nenhum.
     *
     * @param  array<string, mixed>  $dados
     * @return array{formularioId: string, nome: string, numero: int, desde: string}|null
     */
    public function formularioAtual(array $dados): ?array
    {
        $foto = $this->fotoAberta($this->texto($dados, 'acompanhamento_id'));
        $versao = $foto === null ? null : FormularioVersao::query()->find($foto->versao_id);
        if ($foto === null || $versao === null) {
            return null;
        }

        return [
            'formularioId' => $versao->formulario_id,
            'nome' => FormularioPaciente::query()->find($versao->formulario_id)->nome ?? 'Modelo sem nome',
            'numero' => $versao->numero,
            'desde' => $foto->desde->format('Y-m-d'),
        ];
    }

    /**
     * Prévia da troca (abasQueSaem): a versão que entraria e as abas do plano que sairiam.
     *
     * @param  array<string, mixed>  $dados
     * @return array{versaoId: string, numero: int, mesmaVersao: bool, abas: list<array{id: string, titulo: string}>}
     */
    public function formularioPrevia(array $dados): array
    {
        $acompId = $this->texto($dados, 'acompanhamento_id');
        $versao = $this->ultimaVersao($this->texto($dados, 'formulario_id')) ?? throw new AcaoRecusada(self::MSG_FORMULARIO_SEM_VERSAO);
        $foto = $this->fotoAberta($acompId);
        $novas = array_column($this->abasDo($versao->form), 'id');
        $titulos = [];
        foreach ($foto === null ? [] : (array) ($foto->form['abas'] ?? []) as $a) {
            if (is_array($a) && is_string($a['id'] ?? null)) {
                $titulos[$a['id']] = is_string($a['titulo'] ?? null) ? $a['titulo'] : '';
            }
        }
        $saem = PlanoItem::query()->where('acompanhamento_id', $acompId)->where('tipo', 'aba')->where('ativo', true)->whereNotNull('aba_id')->get()
            ->filter(fn (PlanoItem $i): bool => ! in_array($i->aba_id, $novas, true))
            ->sortBy(fn (PlanoItem $i): int => $i->ordem ?? PHP_INT_MAX)
            ->map(fn (PlanoItem $i): array => ['id' => (string) $i->aba_id, 'titulo' => ($titulos[$i->aba_id] ?? '') !== '' ? $titulos[$i->aba_id] : (string) $i->aba_id])
            ->values()->all();

        return ['versaoId' => $versao->id, 'numero' => $versao->numero, 'mesmaVersao' => $foto?->versao_id === $versao->id, 'abas' => $saem];
    }

    /**
     * Tipos de acompanhamento marcados no atendimento (ids, em ordem).
     *
     * @param  array<string, mixed>  $dados
     * @return list<string>
     */
    public function tiposAcompDoAtendimento(array $dados): array
    {
        return AtendimentoTipoAcomp::query()->where('acompanhamento_id', $this->texto($dados, 'acompanhamento_id'))
            ->pluck('tipo_id')->map(fn (mixed $t): string => (string) $t)->sort()->values()->all();
    }

    // ---------- gravações ----------

    /**
     * Troca o formulário da paciente no atendimento (trocarFormulario): fecha a foto em uso, abre outra
     * com a versão publicada atual e tira do plano as abas confirmadas que não existem no novo.
     * As respostas antigas continuam ligadas à foto antiga. Pode repetir.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function formularioTrocar(array $dados): array
    {
        $acompId = $this->texto($dados, 'acompanhamento_id');
        $versao = $this->ultimaVersao($this->texto($dados, 'formulario_id')) ?? throw new AcaoRecusada(self::MSG_FORMULARIO_SEM_VERSAO);
        $esperada = $this->texto($dados, 'versao_id');
        if ($esperada !== '' && $esperada !== $versao->id) {
            throw new AcaoRecusada(self::MSG_FORMULARIO_MUDOU);
        }
        $atend = Acompanhamento::query()->whereKey($acompId)->first() ?? throw new AcaoRecusada(self::MSG_ATEND_SUMIU);
        Paciente::query()->whereKey($atend->paciente_id)->lockForUpdate()->first();
        $aberta = $this->fotoAberta($atend->id);
        if ($aberta === null || $aberta->versao_id !== $versao->id) {
            $hoje = $this->hoje();
            if ($aberta !== null) {
                $desde = $aberta->desde->format('Y-m-d');
                $aberta->update(['ate' => $hoje > $desde ? $hoje : $desde]);
            }
            AtendFormulario::query()->create([
                'acompanhamento_id' => $atend->id, 'paciente_id' => $atend->paciente_id, 'versao_id' => $versao->id,
                'form' => $versao->form, 'desde' => $hoje,
            ]);
        }
        $abas = $this->abasDo($versao->form);
        $novas = array_column($abas, 'id');
        $remover = array_values(array_diff(array_unique($this->ids($dados, 'remover_abas')), $novas));
        if ($remover !== []) {
            PlanoItem::query()->where('acompanhamento_id', $atend->id)->where('tipo', 'aba')->whereIn('aba_id', $remover)->update(['ativo' => false]);
        }
        // As abas do formulário novo entram no plano com a frequência de cada uma (Configurações).
        $base = ['paciente_id' => $atend->paciente_id, 'acompanhamento_id' => $atend->id];
        $this->sincronizarAbas($base, $abas);
        $this->sincronizarRotinasDoFormulario($base, $this->rotinasDo($versao->form));
        $this->audit->record('acompanhamento.formulario.trocado', $atend, null, ['versao' => $versao->id, 'abas_removidas' => count($remover)]);

        return ['ok' => true];
    }

    /**
     * Deixa marcados no atendimento exatamente os tipos de acompanhamento pedidos (definirTiposAcomp). Pode repetir.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function tiposAcompDefinir(array $dados): array
    {
        $atend = Acompanhamento::query()->whereKey($this->texto($dados, 'acompanhamento_id'))->first() ?? throw new AcaoRecusada(self::MSG_ATEND_SUMIU);
        $pedidos = array_values(array_unique($this->ids($dados, 'tipos')));
        if (count($pedidos) !== TipoAcompanhamento::query()->whereIn('id', $pedidos)->count()) {
            throw new AcaoRecusada('Não consegui guardar os tipos de acompanhamento. Tente de novo.');
        }
        $atuais = AtendimentoTipoAcomp::query()->where('acompanhamento_id', $atend->id)->pluck('tipo_id')->map(fn (mixed $t): string => (string) $t)->all();
        $sair = array_values(array_diff($atuais, $pedidos));
        if ($sair !== []) {
            AtendimentoTipoAcomp::query()->where('acompanhamento_id', $atend->id)->whereIn('tipo_id', $sair)->delete();
        }
        foreach (array_diff($pedidos, $atuais) as $tipo) {
            AtendimentoTipoAcomp::query()->create(['acompanhamento_id' => $atend->id, 'paciente_id' => $atend->paciente_id, 'tipo_id' => $tipo]);
        }
        if ($sair !== [] || array_diff($pedidos, $atuais) !== []) {
            $this->audit->record('acompanhamento.tipos.definidos', $atend, null, ['tipos' => count($pedidos)]);
        }

        return ['ok' => true];
    }

    /**
     * Encerra o acompanhamento: status encerrado e fim = o menor entre o fim previsto e hoje (fimAoEncerrar).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function atendimentoEncerrar(array $dados): array
    {
        $atend = Acompanhamento::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada(self::MSG_ATEND_SUMIU);
        if ($atend->status === 'encerrado') {
            return ['ok' => true];
        }
        $hoje = $this->hoje();
        $fim = $atend->fim->format('Y-m-d');
        $inicio = $atend->inicio->format('Y-m-d');
        $novoFim = $fim < $hoje ? $fim : $hoje;
        $atend->update(['status' => 'encerrado', 'fim' => $novoFim < $inicio ? $inicio : $novoFim]);
        $this->audit->record('acompanhamento.atendimento.encerrado', $atend);

        return ['ok' => true];
    }

    /**
     * Transformar consulta em acompanhamento, etapa do período (a MESMA linha passa para o tipo "com
     * período", com o período escolhido; tudo o que estava ligado nela continua). Os tipos e o
     * formulário são as outras etapas (tiposAcomp.definir e formulario.trocar), como no legado.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function atendimentoTransformar(array $dados): array
    {
        $inicio = $this->texto($dados, 'inicio');
        $fim = $this->texto($dados, 'fim');
        $tipoId = $this->texto($dados, 'tipo_atendimento_id');
        $atend = Acompanhamento::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada(self::MSG_ATEND_SUMIU);
        Paciente::query()->whereKey($atend->paciente_id)->lockForUpdate()->first();
        $atend->refresh();

        if ($atend->modalidade !== 'consulta') {
            // Já transformada (resposta perdida) com os mesmos dados: segue; outra mudança: recarregar.
            $igual = $atend->modalidade === 'acompanhamento' && $atend->inicio->format('Y-m-d') === $inicio
                && $atend->fim->format('Y-m-d') === $fim && $atend->tipo_atendimento_id === $tipoId;

            return $igual ? ['ok' => true] : throw new AcaoRecusada(self::MSG_MUDOU);
        }
        $tipo = TipoAtendimento::query()->find($tipoId);
        if ($tipo === null || $tipo->duracao === 'um_dia') {
            throw new AcaoRecusada('Escolha o tipo de atendimento.');
        }
        if (! $this->dataValida($inicio)) {
            throw new AcaoRecusada('Informe a data de início.');
        }
        if (! $this->dataValida($fim)) {
            throw new AcaoRecusada('Informe a data de término.');
        }
        $dataConsulta = $atend->inicio->format('Y-m-d');
        $hoje = $this->hoje();
        if ($inicio < $dataConsulta) {
            throw new AcaoRecusada(self::MSG_INICIO_ANTES_CONSULTA);
        }
        if ($inicio > ($dataConsulta > $hoje ? $dataConsulta : $hoje)) {
            throw new AcaoRecusada(self::MSG_INICIO_FUTURO);
        }
        if ($fim <= $inicio) {
            throw new AcaoRecusada('O término deve ser depois do início.');
        }
        $this->semSobrepor($atend, $inicio, $fim);

        $atend->update(['tipo_atendimento_id' => $tipo->id, 'modalidade' => 'acompanhamento', 'inicio' => $inicio, 'fim' => $fim]);
        $this->audit->record('acompanhamento.consulta.transformada', $atend, null, ['inicio' => $inicio, 'fim' => $fim]);

        return ['ok' => true];
    }

    /**
     * Corrige a data de uma consulta (início e fim juntos) e o dia dos registros de consulta ligados a
     * ela (mudarDataConsulta). Acompanhamento não muda por aqui. Repetir é seguro.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function atendimentoCorrigirData(array $dados): array
    {
        $data = $this->texto($dados, 'data');
        if (! $this->dataValida($data)) {
            throw new AcaoRecusada('Informe a data da consulta.');
        }
        $atend = Acompanhamento::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada(self::MSG_NAO_E_CONSULTA);
        Paciente::query()->whereKey($atend->paciente_id)->lockForUpdate()->first();
        $atend->refresh();
        if ($atend->modalidade !== 'consulta') {
            throw new AcaoRecusada(self::MSG_NAO_E_CONSULTA);
        }
        $this->semSobrepor($atend, $data, $data);
        $atend->update(['inicio' => $data, 'fim' => $data]);
        Consulta::query()->where('acompanhamento_id', $atend->id)->update(['data' => $data]);
        $this->audit->record('acompanhamento.consulta.data_corrigida', $atend, null, ['data' => $data]);

        return ['ok' => true];
    }

    /**
     * Nova queixa ativa (criarQueixa). Número leva a unidade (ex.: kg); o ponto de partida é opcional.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function queixasCriar(array $dados): array
    {
        $paciente = $this->paciente($this->texto($dados, 'paciente_id'));
        $texto = trim($this->texto($dados, 'texto'));
        if ($texto === '') {
            throw new AcaoRecusada('Escreva a queixa.');
        }
        if (mb_strlen($texto) > Atendimentos::LIMITE_QUEIXA) {
            throw new AcaoRecusada('Use até '.Atendimentos::LIMITE_QUEIXA.' letras.');
        }
        $medida = $this->medida($dados);
        $unidade = null;
        if ($medida === 'numero') {
            $unidade = trim($this->texto($dados, 'unidade'));
            if ($unidade === '') {
                throw new AcaoRecusada('Escreva a unidade (ex.: kg).');
            }
            if (mb_strlen($unidade) > Atendimentos::LIMITE_UNIDADE) {
                throw new AcaoRecusada('Use até '.Atendimentos::LIMITE_UNIDADE.' letras.');
            }
        }
        $inicial = $this->valorInicial($medida, $dados['inicial'] ?? null);
        Queixa::query()->create([
            'paciente_id' => $paciente->id, 'texto' => $texto, 'ativa' => true, 'medida' => $medida, 'unidade' => $unidade,
            ...($inicial === null ? [] : ['inicial' => $inicial, 'inicial_em' => $this->hoje()]),
        ]);

        return ['ok' => true];
    }

    /**
     * Dá (ou corrige) o ponto de partida de uma queixa já cadastrada (definirInicial).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function queixasDefinirInicial(array $dados): array
    {
        $queixa = Queixa::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada('Não consegui guardar o ponto de partida. Tente de novo.', 404);
        $valor = $this->valorInicial($this->medida($dados), $dados['valor'] ?? null) ?? throw new AcaoRecusada('Pedido inválido');
        $queixa->update(['inicial' => $valor, 'inicial_em' => $this->hoje()]);

        return ['ok' => true];
    }

    /**
     * Deixa de acompanhar (ativa = false) ou volta a acompanhar. A evolução fica guardada.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function queixasMudarAtiva(array $dados): array
    {
        $queixa = Queixa::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada('Não consegui mudar a queixa. Tente de novo.', 404);
        $queixa->update(['ativa' => $this->booleano($dados, 'ativa')]);

        return ['ok' => true];
    }

    /**
     * Gera o convite de acesso da paciente e invalida os abertos anteriores (nutri_criar_convite).
     * O token só sai nesta resposta: no banco fica o hash. Arquivada não recebe convite.
     *
     * @param  array<string, mixed>  $dados
     * @return array{token: string}
     */
    public function conviteGerar(array $dados): array
    {
        $paciente = Paciente::query()->whereKey($this->texto($dados, 'paciente_id'))->lockForUpdate()->first();
        if ($paciente === null || $paciente->arquivada) {
            throw new AcaoRecusada(self::MSG_CONVITE);
        }
        $agora = now();
        Convite::query()->where('paciente_id', $paciente->id)->whereNull('usado_em')->where('expira_em', '>', $agora)->update(['expira_em' => $agora]);
        $token = bin2hex(random_bytes(20));
        $convite = Convite::query()->create([
            'paciente_id' => $paciente->id, 'token_hash' => hash('sha256', $token), 'expira_em' => $agora->copy()->addDays(self::DIAS_CONVITE),
        ]);
        $this->audit->record('acompanhamento.convite.gerado', $convite);

        return ['token' => $token];
    }

    // ---------- apoio ----------

    private function paciente(string $id): Paciente
    {
        return Paciente::query()->find($id) ?? throw new AcaoRecusada('Paciente não encontrada.', 404);
    }

    /** Períodos não encerrados da mesma paciente não se encostam (a trava 23P01 do legado). */
    private function semSobrepor(Acompanhamento $atend, string $inicio, string $fim): void
    {
        $encosta = Acompanhamento::query()->where('paciente_id', $atend->paciente_id)->whereKeyNot($atend->id)->where('status', '!=', 'encerrado')
            ->whereDate('inicio', '<=', $fim)->whereDate('fim', '>=', $inicio)->exists();
        if ($encosta) {
            throw new AcaoRecusada(self::MSG_SOBREPOSTO);
        }
    }

    private function fotoAberta(string $acompId): ?AtendFormulario
    {
        return $acompId === '' ? null : AtendFormulario::query()->where('acompanhamento_id', $acompId)->whereNull('ate')->first();
    }

    private function ultimaVersao(string $formularioId): ?FormularioVersao
    {
        if ($formularioId === '' || ! FormularioPaciente::query()->whereKey($formularioId)->exists()) {
            return null;
        }

        return FormularioVersao::query()->where('formulario_id', $formularioId)->where('rascunho', false)->orderByDesc('numero')->first();
    }

    /**
     * P#### da paciente no cadastro da Operação (codigoDoCadastroEm do legado): primeiro pelo e-mail;
     * sem e-mail que bata, pelo nome quando há um cadastro só. Dois cadastros sem desempate: null.
     */
    private function codigoDoCadastro(string $nome, string $email): ?string
    {
        $cadastros = CadastroOperacao::query()->whereNotNull('codigo')->get(['codigo', 'nome', 'email'])
            ->filter(fn (CadastroOperacao $c): bool => trim($c->codigo) !== '');
        $unico = function ($lista): ?string {
            $codigos = $lista->map(fn (CadastroOperacao $c): string => trim($c->codigo))->unique()->values();

            return $codigos->count() === 1 ? $codigos->first() : null;
        };
        $mesmoNome = fn (CadastroOperacao $c): bool => $this->chaveDeItem($c->nome) === $nome;
        if ($email !== '') {
            $porEmail = $cadastros->filter(fn (CadastroOperacao $c): bool => mb_strtolower(trim((string) $c->email)) === $email);
            if ($porEmail->isNotEmpty()) {
                return $unico($porEmail) ?? $unico($porEmail->filter($mesmoNome));
            }
        }

        return $nome === '' ? null : $unico($cadastros->filter($mesmoNome));
    }

    /** @param array<string, mixed> $dados */
    private function medida(array $dados): string
    {
        $medida = $this->texto($dados, 'medida');

        return in_array($medida, ['intensidade', 'numero'], true) ? $medida : throw new AcaoRecusada('Pedido inválido');
    }

    /** Ponto de partida (validarInicial do legado): intensidade inteira de 0 a 10; número zero ou mais. null = sem ponto. */
    private function valorInicial(string $medida, mixed $valor): int|float|null
    {
        if ($valor === null) {
            return null;
        }
        if (! is_int($valor) && ! is_float($valor) || ! is_finite((float) $valor) || $valor < 0) {
            throw new AcaoRecusada($medida === 'numero' ? 'Informe um valor de zero para cima.' : 'Escolha uma nota de 0 a 10.');
        }
        if ($medida !== 'numero' && ($valor > 10 || floor((float) $valor) !== (float) $valor)) {
            throw new AcaoRecusada('Escolha uma nota de 0 a 10.');
        }

        return $valor;
    }

    private function hoje(): string
    {
        return CarbonImmutable::now(config()->string('app.display_timezone', 'America/Sao_Paulo'))->format('Y-m-d');
    }

    private function dataValida(string $s): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}

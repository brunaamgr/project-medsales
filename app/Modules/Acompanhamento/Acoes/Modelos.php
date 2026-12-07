<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Formularios\Conferencia;
use App\Modules\Acompanhamento\Models\Anamnese;
use App\Modules\Acompanhamento\Models\AnamneseVersao;
use App\Modules\Acompanhamento\Models\AtendFormulario;
use App\Modules\Acompanhamento\Models\FormularioPaciente;
use App\Modules\Acompanhamento\Models\FormularioVersao;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Configurações > Tipos de consulta (anamneses com uso "consulta") e Formulários da paciente
 * (AC03b, ADR 0013): as gravações que o lib/dados/modelos-form.ts do legado fazia, com as mesmas
 * mensagens. Abrir um modelo carrega o rascunho dele (ou cria um, copiando a última publicada); o
 * editor salva o rascunho sozinho; "Publicar" congela o rascunho como versão nova (número = última
 * publicada + 1). Versão publicada não muda mais (o model recusa) e quem usou uma versão fica com ela.
 */
final readonly class Modelos
{
    use LeDados;

    public const MSG_RASCUNHO_SUMIU = 'Este rascunho não existe mais (foi publicado ou descartado). Recarregue a página.';

    public const MSG_FORM_RECUSADO = 'O banco recusou este conteúdo (por exemplo, uma pergunta “só da equipe” no formulário da paciente). Confira e tente de novo.';

    public const MSG_MODELO_SUMIU = 'Este modelo não existe mais. Recarregue a página.';

    public const MSG_NOME_REPETIDO = 'Já existe um modelo com este nome.';

    /** Tamanho máximo do form de um rascunho (o JSON que a tela manda). */
    private const LIMITE_FORM = 1_000_000;

    /**
     * Espécies do legado: anamneses e tipos de consulta dividem a tabela, separados por `uso`.
     *
     * @var array<string, array{fk: string, uso: string|null}>
     */
    private const ESPECIES = [
        'anamnese' => ['fk' => 'anamnese_id', 'uso' => 'anamnese'],
        'consulta' => ['fk' => 'anamnese_id', 'uso' => 'consulta'],
        'formulario' => ['fk' => 'formulario_id', 'uso' => null],
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Lista da espécie, na ordem da doutora (sem ordem no fim) e depois por nome.
     *
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    public function modelosCarregar(array $dados): array
    {
        $e = $this->especie($dados);
        $modelos = $this->modelos($e)->get();
        $versoes = $this->versoes($e)->whereIn(self::ESPECIES[$e]['fk'], $modelos->modelKeys())->get(['id', self::ESPECIES[$e]['fk'], 'numero', 'rascunho']);

        $lista = $modelos->map(function (Model $m) use ($e, $versoes): array {
            $doModelo = $versoes->where(self::ESPECIES[$e]['fk'], $m->getKey());
            $publicadas = $doModelo->where('rascunho', false);

            return [
                'id' => $m->getKey(),
                'nome' => $m->getAttribute('nome'),
                'arquivado' => (bool) $m->getAttribute('arquivado'),
                'ordem' => $m->getAttribute('ordem'),
                'versao' => $publicadas->isEmpty() ? null : (int) $publicadas->max('numero'),
                'temRascunho' => $doModelo->contains('rascunho', true),
            ];
        })->all();

        usort($lista, fn (array $a, array $b): int => [$a['ordem'] ?? PHP_INT_MAX, $this->chaveDoNome($a['nome'])] <=> [$b['ordem'] ?? PHP_INT_MAX, $this->chaveDoNome($b['nome'])]);

        return $lista;
    }

    /**
     * Modelo novo no fim da lista, com um rascunho número 1 vazio.
     *
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function modelosCriar(array $dados): array
    {
        $e = $this->especie($dados);

        return $this->criarCom($e, $this->nomeValido($dados), $this->formVazio($e), 'criado');
    }

    /**
     * Copia a última publicada (sem publicada, o rascunho) para um modelo novo, como rascunho 1.
     *
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function modelosDuplicar(array $dados): array
    {
        $e = $this->especie($dados);
        $nome = $this->nomeValido($dados);
        $origem = $this->modelo($e, $this->texto($dados, 'id'));
        $versoes = $this->versoesDe($e, $origem);
        $base = $versoes->where('rascunho', false)->sortBy('numero')->last() ?? $versoes->firstWhere('rascunho', true);

        return $this->criarCom($e, $nome, $base instanceof Model ? $this->formDa($base) : $this->formVazio($e), 'duplicado');
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function modelosRenomear(array $dados): array
    {
        $e = $this->especie($dados);
        $nome = $this->nomeValido($dados);
        $todos = $this->modelos($e)->lockForUpdate()->get();
        $modelo = $todos->find($this->texto($dados, 'id')) ?? throw new AcaoRecusada(self::MSG_MODELO_SUMIU, 404);
        $this->recusarNomeRepetido($todos->except([$modelo->getKey()]), $nome);

        $antes = $modelo->getAttribute('nome');
        if ($antes !== $nome) {
            $modelo->update(['nome' => $nome]);
            $this->audit->record('acompanhamento.modelo.renomeado', $modelo, ['nome' => $antes], ['nome' => $nome, 'especie' => $e]);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function modelosArquivar(array $dados): array
    {
        $e = $this->especie($dados);
        $arquivado = $this->booleano($dados, 'arquivado');
        $modelo = $this->modelo($e, $this->texto($dados, 'id'));
        if ((bool) $modelo->getAttribute('arquivado') !== $arquivado) {
            $modelo->update(['arquivado' => $arquivado]);
            $this->audit->record($arquivado ? 'acompanhamento.modelo.arquivado' : 'acompanhamento.modelo.reativado', $modelo, null, ['especie' => $e]);
        }

        return ['ok' => true];
    }

    /**
     * Grava ordem = posição (1, 2, 3...) para cada id, na ordem recebida. O primeiro é o padrão
     * (ex.: o tipo de consulta pré-selecionado numa consulta nova).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function modelosReordenar(array $dados): array
    {
        $e = $this->especie($dados);
        $ids = $this->ids($dados, 'ids');
        if ($ids === [] || count(array_unique($ids)) !== count($ids)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        $modelos = $this->modelos($e)->whereKey($ids)->lockForUpdate()->get()->keyBy(fn (Model $m): string => (string) $m->getKey());
        if ($modelos->count() !== count($ids)) {
            throw new AcaoRecusada(self::MSG_MODELO_SUMIU, 404);
        }

        foreach ($ids as $i => $id) {
            $modelo = $modelos->get($id);
            if ($modelo instanceof Model && $modelo->getAttribute('ordem') !== $i + 1) {
                $modelo->update(['ordem' => $i + 1]);
            }
        }
        $this->audit->record('acompanhamento.modelo.ordenado', null, null, ['especie' => $e, 'ids' => $ids]);

        return ['ok' => true];
    }

    /**
     * Exclui o modelo e as versões dele. Se alguma versão já foi usada num atendimento, o modelo só
     * sai da lista (arquivado) e o que foi preenchido nas pacientes fica guardado. `arquivado` diz
     * qual dos dois aconteceu.
     *
     * @param  array<string, mixed>  $dados
     * @return array{arquivado: bool}
     */
    public function modelosExcluir(array $dados): array
    {
        $e = $this->especie($dados);
        $modelo = $this->modelo($e, $this->texto($dados, 'id'));
        $versoes = $this->versoesDe($e, $modelo);

        if ($this->emUso($e, $versoes->modelKeys())) {
            if (! $modelo->getAttribute('arquivado')) {
                $modelo->update(['arquivado' => true]);
            }
            $this->audit->record('acompanhamento.modelo.arquivado', $modelo, null, ['especie' => $e, 'motivo' => 'em_uso']);

            return ['arquivado' => true];
        }

        $this->audit->record('acompanhamento.modelo.excluido', $modelo, ['especie' => $e, 'nome' => $modelo->getAttribute('nome'), 'versoes' => $versoes->count()]);
        $this->versoes($e)->where(self::ESPECIES[$e]['fk'], $modelo->getKey())->delete();
        $modelo->delete();

        return ['arquivado' => false];
    }

    /**
     * Rascunho do modelo e as versões publicadas (para as travas do editor). Sem rascunho, cria um
     * copiando a última publicada, com número = maior + 1. A trava no modelo garante um rascunho só.
     *
     * @param  array<string, mixed>  $dados
     * @return array{rascunho: array<string, mixed>, publicadas: list<array<string, mixed>>}
     */
    public function modelosRascunho(array $dados): array
    {
        $e = $this->especie($dados);
        $modelo = $this->modelos($e)->whereKey($this->texto($dados, 'id'))->lockForUpdate()->first()
            ?? throw new AcaoRecusada(self::MSG_MODELO_SUMIU, 404);
        $versoes = $this->versoesDe($e, $modelo)->sortBy('numero')->values();
        $publicadas = $versoes->where('rascunho', false)->values();
        $rascunho = $versoes->firstWhere('rascunho', true);

        if (! $rascunho instanceof Model) {
            $ultima = $publicadas->last();
            $rascunho = $this->versoes($e)->create([
                self::ESPECIES[$e]['fk'] => $modelo->getKey(),
                'numero' => (int) $versoes->max('numero') + 1,
                'rascunho' => true,
                'form' => $ultima instanceof Model ? $this->formDa($ultima) : $this->formVazio($e),
            ]);
        }

        return [
            'rascunho' => $this->versaoParaTela($e, $rascunho),
            'publicadas' => $publicadas->map(fn (Model $v): array => $this->versaoParaTela($e, $v))->all(),
        ];
    }

    /**
     * O editor salva o rascunho sozinho. Só rascunho muda; o form vem como texto JSON.
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function modelosSalvarRascunho(array $dados): array
    {
        $e = $this->especie($dados);
        $form = $this->formValido($e, $this->texto($dados, 'form'));
        $versao = $this->rascunhoDaEspecie($e, $this->texto($dados, 'versaoId'));
        $versao->update(['form' => $form]);

        return ['ok' => true];
    }

    /**
     * Publica o rascunho: confere o form e congela como versão número = última publicada + 1.
     *
     * @param  array<string, mixed>  $dados
     * @return array{numero: int}
     */
    public function modelosPublicar(array $dados): array
    {
        $e = $this->especie($dados);
        $versao = $this->rascunhoDaEspecie($e, $this->texto($dados, 'versaoId'));
        $form = $this->formDa($versao);
        $problemas = $e === 'formulario' ? Conferencia::formularioAbas($form) : Conferencia::anamnese($form);
        if ($problemas !== []) {
            throw new AcaoRecusada('Antes de publicar: '.$problemas[0]);
        }

        $fk = self::ESPECIES[$e]['fk'];
        $numero = (int) $this->versoes($e)->where($fk, $versao->getAttribute($fk))->where('rascunho', false)->max('numero') + 1;
        $versao->update(['rascunho' => false, 'numero' => $numero, 'publicada_em' => now()]);
        $this->audit->record('acompanhamento.modelo.publicado', $versao, null, ['especie' => $e, 'modelo_id' => $versao->getAttribute($fk), 'numero' => $numero]);

        return ['numero' => $numero];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function modelosDescartar(array $dados): array
    {
        $e = $this->especie($dados);
        $versao = $this->rascunhoDaEspecie($e, $this->texto($dados, 'versaoId'));
        $fk = self::ESPECIES[$e]['fk'];
        $this->audit->record('acompanhamento.modelo.rascunho_descartado', $versao, ['especie' => $e, 'modelo_id' => $versao->getAttribute($fk), 'numero' => $versao->getAttribute('numero')]);
        $versao->delete();

        return ['ok' => true];
    }

    // ---------- apoio ----------

    /** @param array<string, mixed> $dados */
    private function especie(array $dados): string
    {
        $e = $this->texto($dados, 'especie');

        return isset(self::ESPECIES[$e]) ? $e : throw new AcaoRecusada('Pedido inválido');
    }

    /** @return Builder<Anamnese>|Builder<FormularioPaciente> */
    private function modelos(string $e): Builder
    {
        $uso = self::ESPECIES[$e]['uso'];

        return $uso === null ? FormularioPaciente::query() : Anamnese::query()->where('uso', $uso);
    }

    /** @return Builder<AnamneseVersao>|Builder<FormularioVersao> */
    private function versoes(string $e): Builder
    {
        return $e === 'formulario' ? FormularioVersao::query() : AnamneseVersao::query();
    }

    private function modelo(string $e, string $id): Model
    {
        return $this->modelos($e)->whereKey($id)->first() ?? throw new AcaoRecusada(self::MSG_MODELO_SUMIU, 404);
    }

    /** @return Collection<int, AnamneseVersao>|Collection<int, FormularioVersao> */
    private function versoesDe(string $e, Model $modelo): Collection
    {
        // Um ramo por tabela: assim cada coleção sai com o tipo certo de versão.
        return $e === 'formulario'
            ? FormularioVersao::query()->where('formulario_id', $modelo->getKey())->get()
            : AnamneseVersao::query()->where('anamnese_id', $modelo->getKey())->get();
    }

    /** O rascunho pedido, travado, de um modelo desta espécie; publicado ou sumido não serve. */
    private function rascunhoDaEspecie(string $e, string $versaoId): Model
    {
        $versao = $this->versoes($e)->whereKey($versaoId)->where('rascunho', true)->lockForUpdate()->first();
        $fk = self::ESPECIES[$e]['fk'];
        if (! $versao instanceof Model || ! $this->modelos($e)->whereKey($versao->getAttribute($fk))->exists()) {
            throw new AcaoRecusada(self::MSG_RASCUNHO_SUMIU, 404);
        }

        return $versao;
    }

    /**
     * Modelo novo da espécie no fim da lista, com o rascunho 1.
     *
     * @param  array<string, mixed>  $form
     * @return array{id: string}
     */
    private function criarCom(string $e, string $nome, array $form, string $evento): array
    {
        $config = self::ESPECIES[$e];
        $existentes = $this->modelos($e)->lockForUpdate()->get();
        $this->recusarNomeRepetido($existentes, $nome);

        $modelo = $this->modelos($e)->create(array_filter([
            'nome' => $nome,
            'arquivado' => false,
            'ordem' => (int) $existentes->max(fn (Model $m): int => (int) $m->getAttribute('ordem')) + 1,
            'uso' => $config['uso'],
        ], fn (mixed $v): bool => $v !== null));
        $this->versoes($e)->create([$config['fk'] => $modelo->getKey(), 'numero' => 1, 'rascunho' => true, 'form' => $form]);
        $this->audit->record('acompanhamento.modelo.'.$evento, $modelo, null, ['especie' => $e]);

        return ['id' => (string) $modelo->getKey()];
    }

    /**
     * Alguma versão já está num atendimento? Formulário da paciente: a foto do atendimento
     * (ac_atend_formularios). A anamnese e o tipo de consulta passam a ter uso com a ficha (AC04).
     *
     * @param  array<int, mixed>  $versaoIds
     */
    private function emUso(string $e, array $versaoIds): bool
    {
        return $e === 'formulario' && $versaoIds !== []
            && AtendFormulario::query()->whereIn('versao_id', $versaoIds)->exists();
    }

    /** @return array<string, mixed> */
    private function formVazio(string $e): array
    {
        return $e === 'formulario' ? ['abas' => [], 'boas_vindas' => ''] : ['secoes' => []];
    }

    /** @return array<string, mixed> */
    private function formDa(Model $versao): array
    {
        $form = $versao->getAttribute('form');

        return is_array($form) ? $form : [];
    }

    /**
     * O form do rascunho, conferido como o banco do legado conferia (check): um objeto com as seções
     * (anamnese e tipo de consulta) ou com as abas (formulário da paciente, sem "só da equipe").
     *
     * @return array<string, mixed>
     */
    private function formValido(string $e, string $json): array
    {
        if ($json === '' || strlen($json) > self::LIMITE_FORM) {
            throw new AcaoRecusada(self::MSG_FORM_RECUSADO);
        }
        $form = json_decode($json, true, 64);
        if (! is_array($form) || array_is_list($form)) {
            throw new AcaoRecusada(self::MSG_FORM_RECUSADO);
        }
        $chave = $e === 'formulario' ? 'abas' : 'secoes';
        $partes = $form[$chave] ?? null;
        if (! is_array($partes) || ! array_is_list($partes)) {
            throw new AcaoRecusada(self::MSG_FORM_RECUSADO);
        }
        if ($e === 'formulario') {
            if (array_key_exists('boas_vindas', $form) && ! is_string($form['boas_vindas'])) {
                throw new AcaoRecusada(self::MSG_FORM_RECUSADO);
            }
            foreach ($partes as $aba) {
                foreach ((is_array($aba) && is_array($aba['secoes'] ?? null) ? $aba['secoes'] : []) as $secao) {
                    foreach ((is_array($secao) && is_array($secao['perguntas'] ?? null) ? $secao['perguntas'] : []) as $p) {
                        if (is_array($p) && ($p['so_equipe'] ?? false) === true) {
                            throw new AcaoRecusada(self::MSG_FORM_RECUSADO);
                        }
                    }
                }
            }
        }

        /** @var array<string, mixed> $form */
        return $form;
    }

    /** @return array<string, mixed> */
    private function versaoParaTela(string $e, Model $v): array
    {
        $publicada = $v->getAttribute('publicada_em');

        return [
            'id' => $v->getKey(),
            'modeloId' => $v->getAttribute(self::ESPECIES[$e]['fk']),
            'numero' => (int) $v->getAttribute('numero'),
            'rascunho' => (bool) $v->getAttribute('rascunho'),
            'publicada_em' => $publicada instanceof \DateTimeInterface ? $publicada->format(DATE_ATOM) : null,
            // Objeto mesmo quando vazio (o JSON de [] seria lista).
            'form' => (object) $this->formDa($v),
        ];
    }

    /** @param array<string, mixed> $dados */
    private function nomeValido(array $dados): string
    {
        $nome = $this->nomeLimpo($this->texto($dados, 'nome'));
        if (mb_strlen($nome) < 2) {
            throw new AcaoRecusada('Dê um nome.');
        }
        if (mb_strlen($nome) > 80) {
            throw new AcaoRecusada('Nome muito longo (até 80 letras).');
        }

        return $nome;
    }

    /**
     * Mesmo nome sem olhar maiúsculas nem acentos (o localeCompare "base" do legado).
     *
     * @param  iterable<Model>  $existentes
     */
    private function recusarNomeRepetido(iterable $existentes, string $nome): void
    {
        $chave = $this->chaveDoNome($nome);
        foreach ($existentes as $m) {
            if ($this->chaveDoNome((string) $m->getAttribute('nome')) === $chave) {
                throw new AcaoRecusada(self::MSG_NOME_REPETIDO);
            }
        }
    }

    private function chaveDoNome(mixed $nome): string
    {
        return mb_strtolower(Str::ascii(is_string($nome) ? $nome : ''));
    }
}

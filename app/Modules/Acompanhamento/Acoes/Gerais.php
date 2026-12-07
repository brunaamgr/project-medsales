<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\ModeloReceita;
use App\Modules\Acompanhamento\Models\Mensagem;
use App\Modules\Acompanhamento\Models\Receituario;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Illuminate\Support\Facades\Auth;

/**
 * Configurações > Gerais (AC03c, ADR 0013): o receituário e as mensagens para as pacientes, que o
 * lib/dados/receituario.ts e o lib/dados/mensagens.ts do legado gravavam direto no banco. As regras
 * das telas valem aqui de novo, com as mesmas mensagens.
 */
final readonly class Gerais
{
    use LeDados;

    public const MSG_NOME = 'Escreva o nome que sai na receita.';

    public const MSG_MARGEM = 'Use de 10 a 200 mm.';

    public const MSG_MODELO = 'Não consegui usar o modelo enviado. Envie de novo.';

    public const MSG_MENSAGEM = 'Mensagem inválida. Atualize a página e tente de novo.';

    /** Limites do legado (LIMITES_RECEITUARIO). */
    public const LIMITES = ['nome' => 120, 'registro' => 60, 'especialidade' => 120, 'telefone' => 40, 'email' => 120, 'instagram' => 60, 'endereco' => 240];

    private const TITULO_MAX = 120;

    private const CORPO_MAX = 1000;

    private const HORARIO_MIN = '06:00';

    private const HORARIO_MAX = '20:45';

    /**
     * O que cada mensagem aceita (repete o MENSAGENS do lib/dados/mensagens.ts; mudou lá, muda aqui):
     * tem título, tem horário, pode ser desligada, palavras automáticas e as obrigatórias.
     *
     * @var array<string, array{titulo: bool, horario: bool, desligavel: bool, variaveis: list<string>, obrigatorias?: list<string>}>
     */
    public const MENSAGENS = [
        'push_hora' => ['titulo' => true, 'horario' => false, 'desligavel' => true, 'variaveis' => ['rotina']],
        'push_fim_dia' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => ['faltam', 'total']],
        'push_semana' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => ['rotina', 'feitos', 'meta']],
        'push_mes' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => ['rotina']],
        'push_unica' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => ['rotina']],
        'push_passo_amanha' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => ['passo']],
        'push_passo_atrasado' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => ['passo']],
        'push_medidas' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => []],
        'push_prescricao' => ['titulo' => true, 'horario' => true, 'desligavel' => true, 'variaveis' => []],
        'app_dia_completo' => ['titulo' => false, 'horario' => false, 'desligavel' => true, 'variaveis' => []],
        'app_sequencia' => ['titulo' => false, 'horario' => false, 'desligavel' => true, 'variaveis' => ['dias']],
        'app_peso' => ['titulo' => false, 'horario' => false, 'desligavel' => true, 'variaveis' => ['kg']],
        'whatsapp_convite' => ['titulo' => false, 'horario' => false, 'desligavel' => false, 'variaveis' => ['nome', 'link'], 'obrigatorias' => ['link']],
        'whatsapp_sem_checkin' => ['titulo' => false, 'horario' => false, 'desligavel' => false, 'variaveis' => ['nome']],
        'email_codigo' => ['titulo' => true, 'horario' => false, 'desligavel' => false, 'variaveis' => []],
    ];

    public function __construct(private AuditLogger $audit, private ModeloReceita $modelo) {}

    /**
     * Receituário do cliente; null = ainda não salvou (a tela usa o padrão).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>|null
     */
    public function receituarioCarregar(array $dados): ?array
    {
        $r = Receituario::query()->first();

        return $r === null ? null : $this->receituario($r);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function receituarioSalvar(array $dados): array
    {
        $valores = [];
        foreach (self::LIMITES as $campo => $limite) {
            $texto = trim($this->texto($dados, $campo));
            if (mb_strlen($texto) > $limite) {
                throw new AcaoRecusada("Use até {$limite} letras.");
            }
            $valores[$campo] = $texto === '' ? null : $texto;
        }
        if ($valores['nome'] === null) {
            throw new AcaoRecusada(self::MSG_NOME);
        }
        foreach (['margemTopo' => 'margem_topo', 'margemBase' => 'margem_base'] as $campo => $coluna) {
            $mm = $dados[$campo] ?? null;
            if (! is_int($mm) || $mm < 10 || $mm > 200) {
                throw new AcaoRecusada(self::MSG_MARGEM);
            }
            $valores[$coluna] = $mm;
        }
        $modelo = $dados['modeloCaminho'] ?? null;
        if ($modelo !== null && (! is_string($modelo) || ! $this->modelo->existe($modelo))) {
            throw new AcaoRecusada(self::MSG_MODELO);
        }
        $valores['modelo_caminho'] = $modelo;
        $valores['atualizado_em'] = now();
        $valores['atualizado_por'] = Auth::user()?->name;

        $r = Receituario::query()->lockForUpdate()->first();
        $antes = $r === null ? null : $this->receituario($r);
        $r ??= new Receituario;
        $antigo = $r->modelo_caminho;
        $r->fill($valores)->save();

        $depois = $this->receituario($r);
        $this->audit->record('acompanhamento.receituario.salvo', $r, $antes, $depois);
        // Trocou ou tirou o papel timbrado: o arquivo antigo sai (o legado apagava pela tela).
        if ($antigo !== null && $antigo !== $modelo) {
            $this->modelo->apagar($antigo);
        }

        return $depois;
    }

    /**
     * Grava só o que mudou do padrão; sem nada mudado, volta ao padrão (o salvarMensagem do legado).
     * A tela já manda null no que é igual ao padrão.
     *
     * @param  array<string, mixed>  $dados
     */
    public function mensagensSalvar(array $dados): null
    {
        [$chave, $def] = $this->def($dados);
        $titulo = $this->opcional($dados, 'titulo');
        $corpo = $this->opcional($dados, 'corpo');
        $horario = $this->opcional($dados, 'horario');
        $ativo = $def['desligavel'] ? $this->booleano($dados, 'ativo') : true;

        if ($titulo !== null && (! $def['titulo'] || mb_strlen($titulo) > self::TITULO_MAX || ! $this->soConhecidas($titulo, $def['variaveis']))) {
            throw new AcaoRecusada(self::MSG_MENSAGEM);
        }
        if ($corpo !== null && (mb_strlen($corpo) > self::CORPO_MAX || ! $this->soConhecidas($corpo, $def['variaveis']))) {
            throw new AcaoRecusada(self::MSG_MENSAGEM);
        }
        foreach ($def['obrigatorias'] ?? [] as $k) {
            if ($corpo !== null && ! str_contains($corpo, '{'.$k.'}')) {
                throw new AcaoRecusada("A mensagem precisa ter {{$k}}.");
            }
        }
        if ($horario !== null && (! $def['horario'] || preg_match('/^\d{2}:\d{2}$/', $horario) !== 1 || $horario < self::HORARIO_MIN || $horario > self::HORARIO_MAX)) {
            throw new AcaoRecusada('Escolha entre '.self::HORARIO_MIN.' e '.self::HORARIO_MAX.' (nada de notificação de noite).');
        }

        if ($ativo && $titulo === null && $corpo === null && $horario === null) {
            return $this->mensagensRestaurar(['chave' => $chave]);
        }

        $m = Mensagem::query()->where('chave', $chave)->lockForUpdate()->first();
        $antes = $m === null ? null : $this->mensagem($m);
        $valores = ['ativo' => $ativo, 'titulo' => $titulo, 'corpo' => $corpo, 'horario' => $horario, 'atualizado_em' => now(), 'atualizado_por' => Auth::user()?->name];
        if ($m === null) {
            $m = Mensagem::query()->create(['chave' => $chave] + $valores);
        } else {
            // Chave composta (tenant_id + chave): grava pelo where, com o escopo do cliente.
            Mensagem::query()->where('chave', $chave)->update($valores);
            $m->fill($valores);
        }
        $this->audit->record('acompanhamento.mensagem.salva', $m, $antes, $this->mensagem($m));

        return null;
    }

    /**
     * Volta a mensagem ao texto padrão (apaga o que a clínica mudou).
     *
     * @param  array<string, mixed>  $dados
     */
    public function mensagensRestaurar(array $dados): null
    {
        [$chave] = $this->def($dados);
        $m = Mensagem::query()->where('chave', $chave)->first();
        if ($m !== null) {
            Mensagem::query()->where('chave', $chave)->delete();
            $this->audit->record('acompanhamento.mensagem.restaurada', $m, $this->mensagem($m), null);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{0: string, 1: array{titulo: bool, horario: bool, desligavel: bool, variaveis: list<string>, obrigatorias?: list<string>}}
     */
    private function def(array $dados): array
    {
        $chave = $dados['chave'] ?? null;

        return is_string($chave) && isset(self::MENSAGENS[$chave]) ? [$chave, self::MENSAGENS[$chave]] : throw new AcaoRecusada('Pedido inválido');
    }

    /** @param array<string, mixed> $dados */
    private function opcional(array $dados, string $campo): ?string
    {
        $texto = trim($this->texto($dados, $campo));

        return $texto === '' ? null : $texto;
    }

    /** @param list<string> $conhecidas */
    private function soConhecidas(string $texto, array $conhecidas): bool
    {
        preg_match_all('/\{(\w+)\}/', $texto, $achadas);

        return array_diff($achadas[1], $conhecidas) === [];
    }

    /** @return array<string, mixed> */
    private function receituario(Receituario $r): array
    {
        return [
            'nome' => $r->nome, 'registro' => $r->registro, 'especialidade' => $r->especialidade, 'telefone' => $r->telefone,
            'email' => $r->email, 'instagram' => $r->instagram, 'endereco' => $r->endereco, 'modeloCaminho' => $r->modelo_caminho,
            'margemTopo' => $r->margem_topo, 'margemBase' => $r->margem_base,
        ];
    }

    /** @return array<string, mixed> */
    private function mensagem(Mensagem $m): array
    {
        return ['chave' => $m->chave, 'ativo' => (bool) $m->ativo, 'titulo' => $m->titulo, 'corpo' => $m->corpo, 'horario' => $m->horario];
    }
}

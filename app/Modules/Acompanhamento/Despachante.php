<?php

namespace App\Modules\Acompanhamento;

use App\Core\Modules\Entitlements;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Acompanhamento\Acoes\Atendimentos;
use App\Modules\Acompanhamento\Acoes\Catalogos;
use App\Modules\Acompanhamento\Acoes\Ficha;
use App\Modules\Acompanhamento\Acoes\Gerais;
use App\Modules\Acompanhamento\Acoes\Leituras;
use App\Modules\Acompanhamento\Acoes\Modelos;
use App\Modules\Acompanhamento\Acoes\Molde;
use App\Modules\Acompanhamento\Acoes\Pacientes;
use App\Modules\Acompanhamento\Acoes\Protocolos;
use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Shared\Support\Transaction;

/**
 * Porta de entrada do sb.chamar(acao, dados) das telas do Acompanhamento copiado (ADR 0013).
 * Cada ação tem a classe que a executa e a permissão exigida. Ação que não está aqui ainda não foi copiada.
 */
final readonly class Despachante
{
    /**
     * Ação => classe, permissão e submódulo (ADR 0019). Ler o que várias telas usam fica com a base (painel);
     * a ação de uma tela pede o submódulo dela: a permissão do perfil só vale com o submódulo liberado.
     *
     * @var array<string, array{0: class-string, 1: string, 2: string}>
     */
    public const ACOES = [
        // AC01: Início (painel), agenda da semana, molde, lista de pacientes e mensagens (só leitura).
        'inicio.carregar' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'plano.marcasAntigas' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'agenda.carregar' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'molde.carregar' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'pacientes.lista' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'mensagens.carregar' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'mensagens.ler' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        // AC02a: lista e cadastro de paciente; arquivar e reativar (os botões ficam na ficha, AC04).
        'tiposAcompanhamento.carregar' => [Leituras::class, 'acompanhamento.painel.view', 'painel'],
        'pacientes.inserir' => [Pacientes::class, 'acompanhamento.pacientes.manage', 'pacientes'],
        'pacientes.arquivar' => [Pacientes::class, 'acompanhamento.pacientes.manage', 'ficha'],
        'pacientes.reativar' => [Pacientes::class, 'acompanhamento.pacientes.manage', 'ficha'],
        // AC03a: Configurações > tipos de atendimento e de acompanhamento, protocolos e molde da agenda.
        // Ler fica com quem vê o Acompanhamento (o Novo atendimento usa os catálogos); gravar pede a permissão das Configurações.
        'tiposAtendimento.carregar' => [Catalogos::class, 'acompanhamento.painel.view', 'painel'],
        'tiposAtendimento.criar' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAtendimento.renomear' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAtendimento.mudarDuracao' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAtendimento.arquivar' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAtendimento.ordenar' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAcompanhamento.criar' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAcompanhamento.renomear' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'tiposAcompanhamento.arquivar' => [Catalogos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'protocolos.listar' => [Protocolos::class, 'acompanhamento.painel.view', 'painel'],
        'protocolos.criar' => [Protocolos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'protocolos.atualizar' => [Protocolos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'protocolos.apagar' => [Protocolos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.criarTipo' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.editarTipo' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.apagarTipo' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.criarFaixas' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.editarFaixa' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.editarHorario' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.apagarFaixa' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'molde.salvarFaixaEmDias' => [Molde::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        // AC03b: Configurações > Tipos de consulta e Formulários da paciente (modelos versionados).
        // Ler a lista fica com quem vê o Acompanhamento; abrir o editor cria o rascunho, então pede a permissão das Configurações.
        'modelos.carregar' => [Modelos::class, 'acompanhamento.painel.view', 'painel'],
        'modelos.criar' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.duplicar' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.renomear' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.arquivar' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.reordenar' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.excluir' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.rascunho' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.salvarRascunho' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.publicar' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'modelos.descartar' => [Modelos::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        // AC03c: Configurações > Gerais (receituário e mensagens). O arquivo do papel timbrado vai pelas rotas do receituário.
        'receituario.carregar' => [Gerais::class, 'acompanhamento.painel.view', 'painel'],
        'receituario.salvar' => [Gerais::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'mensagens.salvar' => [Gerais::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        'mensagens.restaurar' => [Gerais::class, 'acompanhamento.configuracoes.manage', 'configuracoes'],
        // AC02b: Novo atendimento de paciente já cadastrada. Ler fica com quem vê o Acompanhamento; criar grava tudo numa transação.
        'novoAtendimento.base' => [Atendimentos::class, 'acompanhamento.painel.view', 'painel'],
        'anamnese.versaoPublicada' => [Atendimentos::class, 'acompanhamento.painel.view', 'painel'],
        'novoAtendimento.executar' => [Atendimentos::class, 'acompanhamento.atendimento.manage', 'atendimento'],
        // AC04a: ficha da paciente (Resumo, Agenda e o menu Ações). Ler fica com quem vê o Acompanhamento;
        // mexer no atendimento, nas queixas e no convite pede a permissão do atendimento; excluir e o acesso
        // ao app pedem a permissão de pacientes.
        'ficha.carregar' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'ficha.queixas' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'ficha.queixasLigadas' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'ficha.respostas' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'ficha.horarios' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'formulario.atual' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'formulario.previa' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'tiposAcomp.doAtendimento' => [Ficha::class, 'acompanhamento.painel.view', 'ficha'],
        'formulario.trocar' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'tiposAcomp.definir' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'atendimento.encerrar' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'atendimento.transformar' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'atendimento.corrigirData' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'queixas.criar' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'queixas.definirInicial' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'queixas.mudarAtiva' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'convite.gerar' => [Ficha::class, 'acompanhamento.atendimento.manage', 'ficha'],
        'pacientes.excluir' => [Pacientes::class, 'acompanhamento.pacientes.manage', 'ficha'],
        'pacientes.acessoApp' => [Pacientes::class, 'acompanhamento.pacientes.manage', 'ficha'],
    ];

    public function __construct(private AccessResolver $access, private Entitlements $entitlements) {}

    /** "inicio.carregar" => "inicioCarregar" (o método da classe da ação). */
    public static function metodo(string $acao): string
    {
        return lcfirst(str_replace(' ', '', ucwords(str_replace('.', ' ', $acao))));
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function executar(User $user, string $acao, array $dados): mixed
    {
        [$classe, $permissao, $tela] = self::ACOES[$acao] ?? throw new AcaoRecusada('Ação ainda não disponível no sistema: '.$acao);

        if (! $this->entitlements->feature('acompanhamento.'.$tela) || ! $this->access->allows($user, $permissao)) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }

        $handler = app($classe);
        $metodo = self::metodo($acao);

        return Transaction::run(fn (): mixed => $handler->{$metodo}($dados));
    }
}

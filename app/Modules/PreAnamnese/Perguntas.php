<?php

namespace App\Modules\PreAnamnese;

use App\Modules\Operacao\Legado\AcaoRecusada;

/**
 * Leitura das perguntas da pré-anamnese (o JSON de preconsulta_config.dados do legado):
 * {versao, titulo_form, pagina?, sucesso, etapas: [{id, tipo: dados_pessoais|pergunta|revisao, campos, condicionais}]}.
 * Usada pelo envio público (conferir respostas) e pelo editor (conferir antes de salvar).
 */
final class Perguntas
{
    /** Tipos que o formulário sabe desenhar (renderCampo do form-render.js). */
    public const TIPOS = ['text', 'cpf', 'textarea', 'tel', 'data', 'select', 'radio', 'checkbox', 'text_numerado', 'arquivos'];

    public const ESCOLHA = ['select', 'radio', 'checkbox'];

    /** O que cada categoria de arquivo pode aceitar (os três chips do editor). */
    public const ACEITA = ['image/*,application/pdf', 'image/*', 'image/*,video/*,application/pdf'];

    public const TAMANHO_MAX = 512 * 1024;

    /** Modelo mínimo do editor quando ainda não há perguntas (edAbrir do legado). */
    public const MODELO_MINIMO = [
        'versao' => 1,
        'titulo_form' => 'Pré anamnese',
        'sucesso' => ['titulo' => 'Recebemos as suas respostas', 'texto' => 'Obrigada pelo preenchimento.', 'assinatura' => 'Até breve.'],
        'etapas' => [
            ['id' => 'dados', 'tipo' => 'dados_pessoais', 'titulo' => 'Seus dados', 'acao' => 'Continuar', 'campos' => [
                ['id' => 'nome', 'tipo' => 'text', 'label' => 'Nome completo', 'placeholder' => 'Nome e sobrenome', 'required' => true],
                ['id' => 'cpf', 'tipo' => 'cpf', 'label' => 'CPF', 'placeholder' => '000.000.000-00', 'required' => true],
            ]],
            ['id' => 'revisao', 'tipo' => 'revisao', 'titulo' => 'Confira suas respostas', 'subtitulo' => 'Dê uma última olhada antes de enviar.', 'acao' => 'Enviar formulário', 'sigilo' => 'Suas informações são confidenciais e protegidas por sigilo médico.'],
        ],
    ];

    /** @param array<string, mixed> $dados */
    public function __construct(public readonly array $dados) {}

    /** @return list<array<string, mixed>> */
    public function etapas(): array
    {
        $etapas = $this->dados['etapas'] ?? [];

        return is_array($etapas) ? array_values(array_filter($etapas, 'is_array')) : [];
    }

    /**
     * @param  array<string, mixed>  $etapa
     * @return list<array<string, mixed>>
     */
    public static function campos(array $etapa): array
    {
        $campos = $etapa['campos'] ?? [];

        return is_array($campos) ? array_values(array_filter($campos, 'is_array')) : [];
    }

    /**
     * @param  array<string, mixed>  $etapa
     * @return array<string, array<string, mixed>>
     */
    public static function condicionais(array $etapa): array
    {
        $cond = $etapa['condicionais'] ?? [];

        return is_array($cond) ? array_filter($cond, 'is_array') : [];
    }

    /**
     * Valores das opções de um campo de escolha.
     *
     * @param  array<string, mixed>  $campo
     * @return list<string>
     */
    public static function valores(array $campo): array
    {
        $opcoes = is_array($campo['opcoes'] ?? null) ? $campo['opcoes'] : [];

        return array_values(array_map(fn ($o): string => (string) ($o['valor'] ?? ''), array_filter($opcoes, 'is_array')));
    }

    /** O "aceita" de uma categoria dos campos de arquivo, ou null se a categoria não existe. */
    public function aceitaDaCategoria(string $categoria): ?string
    {
        foreach ($this->etapas() as $etapa) {
            foreach (self::campos($etapa) as $campo) {
                if (($campo['tipo'] ?? null) !== 'arquivos' || ! is_array($campo['categorias'] ?? null)) {
                    continue;
                }
                foreach ($campo['categorias'] as $cat) {
                    if (is_array($cat) && ($cat['id'] ?? null) === $categoria) {
                        $aceita = (string) ($cat['aceita'] ?? '');

                        return in_array($aceita, self::ACEITA, true) ? $aceita : self::ACEITA[0];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Textos da página que no legado eram fixos (intro, rodapé com CRM, site).
     *
     * @return array{intro: string, rodape: string, site: string}
     */
    public function pagina(): array
    {
        $p = is_array($this->dados['pagina'] ?? null) ? $this->dados['pagina'] : [];
        $site = (string) ($p['site'] ?? '');

        return [
            'intro' => (string) ($p['intro'] ?? "Preencha com o máximo de detalhes possível.\nSomente a equipe da clínica terá acesso às respostas."),
            'rodape' => (string) ($p['rodape'] ?? ''),
            'site' => preg_match('#^https://[^\s"<>]+$#', $site) === 1 ? $site : '',
        ];
    }

    /**
     * Confere as perguntas antes de salvar. O editor do legado salvava qualquer coisa; aqui só o mínimo
     * para o formulário continuar abrindo e as respostas continuarem ligadas: estrutura, tipos conhecidos,
     * ids únicos, nome e CPF na tela de dados e a revisão por último.
     *
     * @return array<string, mixed>
     */
    public static function conferirParaSalvar(mixed $dados): array
    {
        if (! is_array($dados) || ! is_array($dados['etapas'] ?? null) || strlen((string) json_encode($dados)) > self::TAMANHO_MAX) {
            throw new AcaoRecusada('As perguntas vieram incompletas. Recarregue a página e tente de novo.');
        }
        $ids = [];
        $temNome = $temCpf = false;
        $etapas = array_values($dados['etapas']);
        foreach ($etapas as $i => $etapa) {
            if (! is_array($etapa) || ! in_array($etapa['tipo'] ?? null, ['dados_pessoais', 'pergunta', 'revisao'], true)) {
                throw new AcaoRecusada('As perguntas vieram incompletas. Recarregue a página e tente de novo.');
            }
            if ($etapa['tipo'] === 'revisao' && $i !== count($etapas) - 1) {
                throw new AcaoRecusada('A tela de revisão precisa ser a última.');
            }
            $todos = [...self::campos($etapa), ...array_values(self::condicionais($etapa))];
            foreach ($todos as $campo) {
                $id = $campo['id'] ?? null;
                if (! is_string($id) || preg_match('/^[A-Za-z0-9_]{1,60}$/', $id) !== 1 || ! in_array($campo['tipo'] ?? null, self::TIPOS, true)) {
                    throw new AcaoRecusada('Há um campo sem tipo de resposta. Confira as telas e tente de novo.');
                }
                if (isset($ids[$id])) {
                    throw new AcaoRecusada('Há dois campos com o mesmo código. Recarregue a página e tente de novo.');
                }
                $ids[$id] = true;
                if ($etapa['tipo'] === 'dados_pessoais') {
                    $temNome = $temNome || $id === 'nome';
                    $temCpf = $temCpf || $id === 'cpf';
                }
            }
        }
        if (! $temNome || ! $temCpf) {
            throw new AcaoRecusada('A tela de dados precisa ter o nome e o CPF.');
        }

        return $dados;
    }
}

<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\AplicacaoInjetavel;
use App\Modules\Operacao\Pinhabel\Models\Beneficiario;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\CategoriaDespesa;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\DespesaFixa;
use App\Modules\Operacao\Pinhabel\Models\EmailAgenda;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimento;
use App\Modules\Operacao\Pinhabel\Models\EstoqueMovimentoLog;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\GoogleFila;
use App\Modules\Operacao\Pinhabel\Models\Hospital;
use App\Modules\Operacao\Pinhabel\Models\InjetavelLote;
use App\Modules\Operacao\Pinhabel\Models\InjetavelMovimento;
use App\Modules\Operacao\Pinhabel\Models\InjetavelProduto;
use App\Modules\Operacao\Pinhabel\Models\Paciente;
use App\Modules\Operacao\Pinhabel\Models\ParcelaCartao;
use App\Modules\Operacao\Pinhabel\Models\PedidoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\Saida;
use App\Modules\Operacao\Pinhabel\Models\SubcategoriaDespesa;
use App\Modules\Operacao\Pinhabel\Models\Temperatura;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\Operacao\Pinhabel\Models\VendaProtocolo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * PB12 (ADR 0015): importa a Operação da Pinhabel a partir do export do Supabase dela (CSV com as colunas
 * "tabela" e "dados", uma linha por tabela, dados em JSON). Grava no cliente do TenantContext atual,
 * tabela a tabela nas pin_*, com os valores como estão no legado. Não chama o Google nem envia e-mail.
 * Quem chama abre a transação: ou grava tudo, ou nada.
 */
final class Importador
{
    /** Tabelas do export que entram, e para onde. */
    public const TABELAS = [
        'catalogos' => 'pin_catalogos', 'hospitais' => 'pin_hospitais', 'emails_agenda' => 'pin_emails_agenda',
        'catalogo_categorias_despesa' => 'pin_categorias_despesa', 'catalogo_subcategorias_despesa' => 'pin_subcategorias_despesa',
        'beneficiarios' => 'pin_beneficiarios', 'pacientes' => 'pin_pacientes', 'consultas' => 'pin_consultas',
        'entradas' => 'pin_entradas', 'agenda_cirurgica' => 'pin_agenda_cirurgica', 'fechamento_cirurgia' => 'pin_fechamentos_cirurgia',
        'parcelas_cartao' => 'pin_parcelas_cartao', 'pedidos_cirurgia' => 'pin_pedidos_cirurgia', 'vendas_produtos' => 'pin_vendas_produtos',
        'vendas_servicos' => 'pin_vendas_protocolos', 'estoque_movimentos' => 'pin_estoque_movimentos',
        'mounjaro_produtos' => 'pin_injetaveis_produtos', 'mounjaro_lotes' => 'pin_injetaveis_lotes',
        'mounjaro_movimentos' => 'pin_injetaveis_movimentos', 'aplicacoes_mounjaro' => 'pin_aplicacoes_injetaveis',
        'temperaturas' => 'pin_temperaturas', 'saidas' => 'pin_saidas', 'despesas_fixas' => 'pin_despesas_fixas',
    ];

    /** Tabelas do export que ficam de fora, com o motivo (aparece no relatório). */
    public const FORA = [
        'medicos' => 'os médicos já vêm no catálogo "medicos"',
        'medicos_precos' => 'o SaaS ainda não tem preço por médico',
        'operadores' => 'login e permissões são do SaaS (Equipe e Perfis)',
        'config_clinica' => 'dados da clínica ficam no cadastro do cliente',
        'estoque_mounjaro' => 'controle antigo, trocado pelo estoque por lote',
        'orcamentos' => 'vazia no legado; orçamento é venda "Em aberto"',
        'acoes' => 'histórico da Auditoria entra só na migração definitiva',
        'mounjaro_auditoria' => 'histórico da Auditoria entra só na migração definitiva',
    ];

    /** Ordem para apagar antes de importar de novo (filhos antes dos pais). pin_pessoas fica: é ligada às contas do SaaS. */
    private const APAGAR = [
        GoogleFila::class, AplicacaoInjetavel::class, InjetavelMovimento::class, InjetavelLote::class, InjetavelProduto::class,
        Temperatura::class, EstoqueMovimentoLog::class, EstoqueMovimento::class, VendaProduto::class, VendaProtocolo::class,
        ParcelaCartao::class, FechamentoCirurgia::class, AgendaCirurgica::class, PedidoCirurgia::class, Entrada::class,
        Consulta::class, Saida::class, DespesaFixa::class, Beneficiario::class, SubcategoriaDespesa::class,
        CategoriaDespesa::class, Paciente::class, Hospital::class, EmailAgenda::class, Catalogo::class,
    ];

    /** @var list<string> */
    private array $avisos = [];

    /** @var array<string, int> */
    private array $gravados = [];

    /**
     * Lê um ou mais CSVs do export e junta as tabelas.
     *
     * @param  list<string>  $arquivos
     * @return array<string, list<array<string, mixed>>>
     */
    public static function ler(array $arquivos): array
    {
        $tabelas = [];
        foreach (self::lerJson($arquivos) as $nome => $json) {
            /** @var list<array<string, mixed>> $dados */
            $dados = json_decode($json, true);
            $tabelas[$nome] = $dados;
        }

        return $tabelas;
    }

    /**
     * O JSON de cada tabela, já conferido, sem converter.
     *
     * @param  list<string>  $arquivos
     * @return array<string, string>
     */
    public static function lerJson(array $arquivos): array
    {
        $tabelas = [];
        foreach ($arquivos as $arquivo) {
            $f = is_file($arquivo) ? fopen($arquivo, 'r') : false;
            if ($f === false) {
                throw new RuntimeException("Arquivo não encontrado: {$arquivo}");
            }
            $cabecalho = fgetcsv($f, null, ',', '"', '');
            $cabecalho = is_array($cabecalho) ? array_map(fn ($c): string => trim((string) $c, "\u{FEFF} "), $cabecalho) : [];
            if ($cabecalho !== ['tabela', 'dados']) {
                fclose($f);
                throw new RuntimeException("O arquivo {$arquivo} não tem as colunas \"tabela\" e \"dados\" do export.");
            }
            while (($linha = fgetcsv($f, null, ',', '"', '')) !== false) {
                if (count($linha) < 2) {
                    continue;
                }
                $nome = (string) $linha[0];
                $json = (string) $linha[1];
                $json = $json === '' || $json === 'null' ? '[]' : $json;
                if (! is_array(json_decode($json))) {
                    fclose($f);
                    throw new RuntimeException("A tabela {$nome} veio cortada ou inválida no arquivo {$arquivo}.");
                }
                $tabelas[$nome] = $json;
            }
            fclose($f);
        }

        return $tabelas;
    }

    /** Quantas linhas da Operação da Pinhabel o cliente atual já tem. */
    public static function existentes(): int
    {
        return Paciente::query()->count() + Entrada::query()->count() + Consulta::query()->count() + Saida::query()->count();
    }

    /** Apaga a Operação da Pinhabel do cliente atual (só ela), para importar de novo. */
    public static function apagar(): void
    {
        foreach (self::APAGAR as $classe) {
            $classe::query()->delete();
        }
    }

    /**
     * Grava tudo no cliente atual. $comGoogle mantém os eventos do Google e os e-mails da agenda ativos
     * (só na migração definitiva); sem ele, a importação de teste nunca mexe na agenda real.
     *
     * @param  array<string, list<array<string, mixed>>>  $t
     * @return array{gravados: array<string, int>, avisos: list<string>}
     */
    public function importar(array $t, bool $comGoogle = false): array
    {
        $this->avisos = [];
        $this->gravados = [];

        $this->cadastros($t, $comGoogle);
        $pacientes = $this->pacientes($t['pacientes'] ?? []);
        $this->atendimentos($t, $pacientes, $comGoogle);
        $this->financeiro($t);
        $this->vendasEEstoque($t);
        $this->injetaveis($t);

        foreach (array_keys($t) as $tabela) {
            if (! isset(self::TABELAS[$tabela]) && ! isset(self::FORA[$tabela])) {
                $this->avisos[] = "Tabela {$tabela} não é da Operação e foi ignorada.";
            }
        }

        return ['gravados' => $this->gravados, 'avisos' => $this->avisos];
    }

    /** @param array<string, list<array<string, mixed>>> $t */
    private function cadastros(array $t, bool $comGoogle): void
    {
        foreach ($t['catalogos'] ?? [] as $r) {
            $this->criar(Catalogo::class, 'catalogos', $r, [
                'tipo' => self::txt($r['tipo']), 'nome' => self::txt($r['nome']), 'valor' => $r['valor'] ?? null, 'numeracoes' => $r['numeracoes'] ?? null,
            ]);
        }
        foreach ($t['hospitais'] ?? [] as $r) {
            $this->criar(Hospital::class, 'hospitais', $r, ['nome' => self::txt($r['nome']), 'endereco' => $r['endereco'] ?? null]);
        }
        foreach ($t['emails_agenda'] ?? [] as $r) {
            $this->criar(EmailAgenda::class, 'emails_agenda', $r, [
                'nome' => $r['nome'] ?? null, 'email' => self::txt($r['email']), 'ativo' => $comGoogle && (bool) ($r['ativo'] ?? true),
            ]);
        }

        $categorias = [];
        foreach ($t['catalogo_categorias_despesa'] ?? [] as $r) {
            $categorias[(string) $r['id']] = $this->criar(CategoriaDespesa::class, 'catalogo_categorias_despesa', $r, [
                'nome' => self::txt($r['nome']), 'ordem' => (int) ($r['ordem'] ?? 0),
            ], $r['criado_em'] ?? null)->getKey();
        }
        foreach ($t['catalogo_subcategorias_despesa'] ?? [] as $r) {
            $categoria = $categorias[(string) ($r['categoria_id'] ?? '')] ?? null;
            if ($categoria === null) {
                $this->avisos[] = 'Subcategoria de despesa sem categoria, não importada: '.self::txt($r['nome']);

                continue;
            }
            $this->criar(SubcategoriaDespesa::class, 'catalogo_subcategorias_despesa', $r, [
                'categoria_id' => $categoria, 'nome' => self::txt($r['nome']), 'ordem' => (int) ($r['ordem'] ?? 0),
            ], $r['criado_em'] ?? null);
        }
        foreach ($t['beneficiarios'] ?? [] as $r) {
            $nome = trim(self::txt($r['nome']));
            $this->criar(Beneficiario::class, 'beneficiarios', $r, [
                'nome' => $nome, 'nome_busca' => mb_strtolower($nome), 'categoria_padrao' => $r['categoria_padrao'] ?? null,
                'subcategoria_padrao' => $r['subcategoria_padrao'] ?? null, 'sem_padrao' => (bool) ($r['sem_padrao'] ?? false),
            ], $r['criado_em'] ?? null);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @return array<string, int|null> nome normalizado → id (null quando o nome se repete)
     */
    private function pacientes(array $linhas): array
    {
        $proximo = 1 + max([0, ...array_map(fn (array $r): int => (int) preg_replace('/\D/', '', (string) ($r['codigo'] ?? '')), $linhas)]);
        $porNome = [];
        foreach ($linhas as $r) {
            $codigo = trim((string) ($r['codigo'] ?? ''));
            if ($codigo === '') {
                $codigo = 'P'.str_pad((string) $proximo++, 4, '0', STR_PAD_LEFT);
                $this->avisos[] = "Paciente sem código no legado recebeu o código {$codigo}.";
            }
            $p = $this->criar(Paciente::class, 'pacientes', $r, [
                'codigo' => $codigo, 'nome_completo' => trim(self::txt($r['nome_completo'])), 'cpf' => $r['cpf'] ?? null, 'rg' => $r['rg'] ?? null,
                'data_nascimento' => $r['data_nascimento'] ?? null, 'email' => $r['email'] ?? null, 'telefone' => $r['telefone'] ?? null,
                'genero' => $r['genero'] ?? null, 'cep' => $r['cep'] ?? null, 'endereco' => $r['endereco'] ?? null, 'numero' => $r['numero'] ?? null,
                'complemento' => $r['complemento'] ?? null, 'bairro' => $r['bairro'] ?? null, 'cidade' => $r['cidade'] ?? null,
                'convenio' => $r['convenio'] ?? null, 'cadastro_finalizado' => $r['cadastro_finalizado'] ?? null,
            ], $r['created_at'] ?? null, $r['updated_at'] ?? null);
            $chave = Paciente::normalizarNome((string) $p->getAttribute('nome_completo'));
            $porNome[$chave] = array_key_exists($chave, $porNome) ? null : (int) $p->getKey();
        }

        return $porNome;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $t
     * @param  array<string, int|null>  $pacientes
     */
    private function atendimentos(array $t, array $pacientes, bool $comGoogle): void
    {
        foreach ($t['consultas'] ?? [] as $r) {
            $this->criar(Consulta::class, 'consultas', $r, [
                'codigo' => self::txt($r['codigo']), 'paciente_id' => $pacientes[Paciente::normalizarNome(self::txt($r['paciente']))] ?? null,
                'paciente' => self::txt($r['paciente']), 'data_agendamento' => $r['data_agendamento'] ?? null, 'data_consulta' => $r['data_consulta'] ?? null,
                'consultora' => $r['consultora'] ?? null, 'medico' => $r['medico'] ?? 'Pinhabel', 'tipo_atendimento' => $r['tipo_atendimento'] ?? null,
                'reserva' => $r['reserva'] ?? null, 'tipo_consulta' => $r['tipo_consulta'] ?? null, 'local' => $r['local'] ?? null,
                'valor_consulta' => $r['valor_consulta'] ?? 0, 'status' => $r['status'] ?? 'Ativa',
            ] + self::nf($r));
        }
        foreach ($t['agenda_cirurgica'] ?? [] as $r) {
            $this->criar(AgendaCirurgica::class, 'agenda_cirurgica', $r, [
                'codigo' => self::txt($r['codigo']), 'data' => $r['data'] ?? null, 'horario' => $r['horario'] ?? null, 'paciente' => self::txt($r['paciente']),
                'telefone' => $r['telefone'] ?? null, 'convenio' => $r['convenio'] ?? 'PARTICULAR', 'hospital' => $r['hospital'] ?? null,
                'procedimento' => $r['procedimento'] ?? null, 'medico' => $r['medico'] ?? null, 'descricao' => $r['descricao'] ?? null,
                'observacoes' => $r['observacoes'] ?? null, 'status' => $r['status'] ?? 'Ativa',
                'calendar_event_id' => $comGoogle ? ($r['calendar_event_id'] ?? null) : null,
            ]);
        }
        foreach ($t['fechamento_cirurgia'] ?? [] as $r) {
            $this->criar(FechamentoCirurgia::class, 'fechamento_cirurgia', $r, [
                'codigo' => self::txt($r['codigo']), 'id_paciente' => $r['id_paciente'] ?? null, 'paciente' => self::txt($r['paciente']),
                'consultora' => $r['consultora'] ?? null, 'data_fechamento' => $r['data_fechamento'] ?? null, 'data_cirurgia' => $r['data_cirurgia'] ?? null,
                'valor' => $r['valor'] ?? 0, 'valor_reserva' => $r['valor_reserva'] ?? 0, 'status' => $r['status'] ?? 'Fechada',
            ] + self::nf($r));
        }
        foreach ($t['pedidos_cirurgia'] ?? [] as $r) {
            $this->criar(PedidoCirurgia::class, 'pedidos_cirurgia', $r, [
                'codigo' => self::txt($r['codigo']), 'data_pedido' => $r['data_pedido'] ?? null, 'paciente' => self::txt($r['paciente']),
                'convenio' => $r['convenio'] ?? null, 'status' => $r['status'] ?? 'Aguardando aprovação', 'consultora' => $r['consultora'] ?? null,
                'observacoes' => $r['observacoes'] ?? null, 'concluido' => (bool) ($r['concluido'] ?? false),
            ], $r['created_at'] ?? null);
        }
    }

    /** @param array<string, list<array<string, mixed>>> $t */
    private function financeiro(array $t): void
    {
        foreach ($t['entradas'] ?? [] as $r) {
            $this->criar(Entrada::class, 'entradas', $r, [
                'chave' => self::txt($r['chave']), 'id_paciente' => $r['id_paciente'] ?? null, 'id_referencia' => $r['id_referencia'] ?? null,
                'data' => $r['data'] ?? null, 'paciente' => $r['paciente'] ?? null, 'origem' => $r['origem'] ?? null,
                'forma_pagamento' => $r['forma_pagamento'] ?? null, 'parcelas' => (int) ($r['parcelas'] ?? 1) ?: 1, 'valor' => $r['valor'] ?? 0,
                'tipo' => $r['tipo'] ?? null, 'tipo_lancamento' => $r['tipo_lancamento'] ?? null, 'status' => $r['status'] ?? 'Ativa',
            ] + self::nf($r));
        }
        foreach ($t['parcelas_cartao'] ?? [] as $r) {
            $this->criar(ParcelaCartao::class, 'parcelas_cartao', $r, [
                'chave' => self::txt($r['chave']), 'id_paciente' => $r['id_paciente'] ?? null, 'id_cirurgia' => $r['id_cirurgia'] ?? null,
                'data' => $r['data'], 'paciente' => $r['paciente'] ?? null, 'valor_parcela' => $r['valor_parcela'] ?? 0, 'parcelas' => (int) ($r['parcelas'] ?? 1),
            ]);
        }
        foreach ($t['despesas_fixas'] ?? [] as $r) {
            $this->avisos[] = 'Despesa fixa do legado não importada (a tabela veio com dados, confira o formato): '.self::txt($r['nome'] ?? '');
        }
        foreach ($t['saidas'] ?? [] as $r) {
            $this->criar(Saida::class, 'saidas', $r, [
                'chave' => self::txt($r['chave']), 'data' => $r['data'] ?? null, 'descricao' => $r['descricao'] ?? null, 'categoria' => $r['categoria'] ?? null,
                'subcategoria' => $r['subcategoria'] ?? null, 'beneficiario' => $r['beneficiario'] ?? null, 'observacao' => $r['observacao'] ?? null,
                'valor' => $r['valor'] ?? 0, 'forma_pagamento' => $r['forma_pagamento'] ?? null, 'parcelas' => (int) ($r['parcelas'] ?? 1) ?: 1,
                'mes_competencia' => $r['mes_competencia'] ?? null, 'data_vencimento' => $r['data_vencimento'] ?? null, 'despesa_fixa_id' => null,
                'pendente_confirmacao' => (bool) ($r['pendente_confirmacao'] ?? false), 'status' => $r['status'] ?? 'Ativa',
            ]);
        }
    }

    /** @param array<string, list<array<string, mixed>>> $t */
    private function vendasEEstoque(array $t): void
    {
        foreach ($t['vendas_produtos'] ?? [] as $r) {
            $this->criar(VendaProduto::class, 'vendas_produtos', $r, [
                'codigo' => self::txt($r['codigo']), 'data' => $r['data'] ?? null, 'paciente' => $r['paciente'] ?? null, 'consultora' => $r['consultora'] ?? null,
                'produto' => $r['produto'] ?? null, 'numeracao' => $r['numeracao'] ?? null, 'valor' => $r['valor'] ?? 0,
                'forma_pagamento' => $r['forma_pagamento'] ?? null, 'comissao' => $r['comissao'] ?? 0, 'orcamento' => $r['orcamento'] ?? 'Fechado',
                'status' => $r['status'] ?? 'Ativa',
            ] + self::nf($r));
        }
        foreach ($t['vendas_servicos'] ?? [] as $r) {
            $this->criar(VendaProtocolo::class, 'vendas_servicos', $r, [
                'codigo' => self::txt($r['codigo']), 'data' => $r['data'] ?? null, 'paciente' => $r['paciente'] ?? null, 'consultora' => $r['consultora'] ?? null,
                'servico' => $r['servico'] ?? null, 'valor' => $r['valor'] ?? 0, 'forma_pagamento' => $r['forma_pagamento'] ?? null,
                'comissao' => $r['comissao'] ?? 0, 'status' => $r['status'] ?? 'Ativa',
            ] + self::nf($r));
        }
        foreach ($t['estoque_movimentos'] ?? [] as $r) {
            $this->criar(EstoqueMovimento::class, 'estoque_movimentos', $r, [
                'chave' => self::txt($r['chave']), 'produto' => self::txt($r['produto']), 'numeracao' => (string) ($r['numeracao'] ?? ''),
                'tipo' => self::txt($r['tipo']), 'quantidade' => (int) ($r['quantidade'] ?? 0), 'data' => $r['data'], 'origem' => $r['origem'] ?? null,
                'observacao' => $r['observacao'] ?? null, 'operador' => $r['operador'] ?? null,
            ], $r['created_at'] ?? null);
        }
        foreach ($t['temperaturas'] ?? [] as $r) {
            $this->criar(Temperatura::class, 'temperaturas', $r, [
                'local' => self::txt($r['local']), 'temperatura' => $r['temperatura'], 'faixa_min' => $r['faixa_min'], 'faixa_max' => $r['faixa_max'],
                'dentro_faixa' => (bool) $r['dentro_faixa'], 'data' => $r['data'], 'hora' => $r['hora'] ?? null, 'operador' => $r['operador'] ?? null,
                'observacoes' => $r['observacoes'] ?? null,
            ], $r['created_at'] ?? null);
        }
    }

    /** @param array<string, list<array<string, mixed>>> $t */
    private function injetaveis(array $t): void
    {
        $produtos = [];
        foreach ($t['mounjaro_produtos'] ?? [] as $r) {
            $produtos[(string) $r['id']] = (int) $this->criar(InjetavelProduto::class, 'mounjaro_produtos', $r, [
                'codigo' => self::txt($r['codigo']), 'nome' => self::txt($r['nome']), 'unidade_medida' => $r['concentracao'] ?? 'mg',
                'fabricante' => $r['fabricante'] ?? null, 'unidade' => $r['unidade'] ?? 'un', 'estoque_minimo' => $r['estoque_minimo'] ?? 0,
                'status' => $r['status'] ?? 'Ativo',
            ], $r['created_at'] ?? null)->getKey();
        }

        /** @var array<string, array{0: int, 1: string}> $lotes legado → [id, public_id] */
        $lotes = [];
        foreach ($t['mounjaro_lotes'] ?? [] as $r) {
            $produto = $produtos[(string) ($r['produto_id'] ?? '')] ?? null;
            if ($produto === null) {
                $this->avisos[] = 'Lote sem produto, não importado: '.self::txt($r['codigo']);

                continue;
            }
            $lote = $this->criar(InjetavelLote::class, 'mounjaro_lotes', $r, [
                'codigo' => self::txt($r['codigo']), 'produto_id' => $produto, 'numero_lote' => (string) ($r['numero_lote'] ?? ''), 'dose' => $r['dose'] ?? null,
                'data_fabricacao' => $r['data_fabricacao'] ?? null, 'data_validade' => $r['data_validade'], 'quantidade_inicial' => $r['quantidade_inicial'],
                'quantidade_disponivel' => $r['quantidade_disponivel'], 'valor_unitario' => $r['valor_unitario'] ?? null, 'valor_total' => $r['valor_total'] ?? null,
                'data_entrada' => $r['data_entrada'], 'fornecedor' => $r['fornecedor'] ?? null, 'numero_nf' => $r['numero_nf'] ?? null,
                'local_armazenamento' => $r['local_armazenamento'] ?? null, 'responsavel' => $r['responsavel'] ?? null, 'observacoes' => $r['observacoes'] ?? null,
                'situacao' => $r['situacao'] ?? 'Disponível',
            ], $r['created_at'] ?? null);
            $lotes[(string) $r['id']] = [(int) $lote->getKey(), (string) $lote->getAttribute('public_id')];
        }

        foreach ($t['mounjaro_movimentos'] ?? [] as $r) {
            $this->criar(InjetavelMovimento::class, 'mounjaro_movimentos', $r, [
                'chave' => self::txt($r['chave']), 'tipo' => self::txt($r['tipo']), 'produto_id' => $produtos[(string) ($r['produto_id'] ?? '')] ?? null,
                'lote_id' => ($lotes[(string) ($r['lote_id'] ?? '')] ?? [null])[0], 'quantidade' => $r['quantidade'] ?? 0, 'data' => $r['data'],
                'paciente' => $r['paciente'] ?? null, 'medico' => $r['medico'] ?? null, 'dosagem' => $r['dosagem'] ?? null, 'responsavel' => $r['responsavel'] ?? null,
                'local_origem' => $r['local_origem'] ?? null, 'local_destino' => $r['local_destino'] ?? null, 'observacoes' => $r['observacoes'] ?? null,
            ], $r['created_at'] ?? null);
        }

        $semLote = 0;
        foreach ($t['aplicacoes_mounjaro'] ?? [] as $r) {
            $baixas = null;
            if (is_array($r['lote_baixas'] ?? null)) {
                $baixas = [];
                foreach ($r['lote_baixas'] as $b) {
                    $lote = $lotes[(string) ($b['lote_id'] ?? '')] ?? null;
                    $semLote += $lote === null ? 1 : 0;
                    // Lote apagado no legado: a baixa fica sem lote e o cancelamento não devolve nada a ele.
                    $baixas[] = ['lote_id' => $lote[1] ?? '', 'qtd' => $b['qtd'] ?? 0];
                }
            }
            $this->criar(AplicacaoInjetavel::class, 'aplicacoes_mounjaro', $r, [
                'data' => $r['data'], 'paciente' => self::txt($r['paciente']), 'quantidade' => self::txt($r['quantidade']), 'lote' => $r['lote'] ?? null,
                'status' => $r['status'] ?? 'Ativa', 'origem_estoque' => $r['origem_estoque'] ?? 'legado', 'lote_baixas' => $baixas,
            ]);
        }
        if ($semLote > 0) {
            $this->avisos[] = "{$semLote} baixa(s) de aplicação apontam para lote que não existe mais no legado; cancelar essas aplicações não devolve estoque.";
        }
    }

    /**
     * @param  class-string<Model>  $classe
     * @param  array<string, mixed>  $origem
     * @param  array<string, mixed>  $campos
     */
    private function criar(string $classe, string $tabela, array $origem, array $campos, mixed $criadoEm = null, mixed $alteradoEm = null): Model
    {
        $model = new $classe;
        $model->forceFill($campos);
        if (is_string($criadoEm) && $criadoEm !== '') {
            $model->setAttribute('created_at', Carbon::parse($criadoEm));
            $model->setAttribute('updated_at', Carbon::parse(is_string($alteradoEm) && $alteradoEm !== '' ? $alteradoEm : $criadoEm));
        }
        try {
            $model->save();
        } catch (Throwable $e) {
            $ref = $origem['codigo'] ?? $origem['chave'] ?? $origem['id'] ?? '?';
            throw new RuntimeException("Erro ao gravar {$tabela} ({$ref}): ".$e->getMessage(), 0, $e);
        }
        $this->gravados[$tabela] = ($this->gravados[$tabela] ?? 0) + 1;

        return $model;
    }

    /**
     * Campos de nota fiscal, iguais em consultas, entradas, cirurgias e vendas.
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private static function nf(array $r): array
    {
        return [
            'nf_solicitada' => $r['nf_solicitada'] ?? null, 'status_nf' => $r['status_nf'] ?? null,
            'valor_nf' => $r['valor_nf'] ?? null, 'data_envio_nf' => $r['data_envio_nf'] ?? null,
        ];
    }

    private static function txt(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }
}

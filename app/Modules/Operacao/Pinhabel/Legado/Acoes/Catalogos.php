<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Catalogo;
use App\Modules\Operacao\Pinhabel\Models\EmailAgenda;
use App\Modules\Operacao\Pinhabel\Models\Hospital;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Catálogos da engrenagem e e-mails da agenda (PB02). Mesmas entradas, saídas e mensagens do
 * lib/catalogos.mjs e lib/emails_agenda.mjs da ponte da Pinhabel; dados no MySQL, por cliente.
 */
final readonly class Catalogos
{
    use Dados;

    /** Tipos da tabela catalogos (hospitais e emails_agenda ficam à parte). */
    public const TIPOS = [
        'servicos', 'tipos_consulta', 'tipos_atendimento', 'procedimentos',
        'produtos', 'medicos', 'locais', 'tipos_lancamento', 'convenios',
        'subcategorias_saida', 'formas_pagamento', 'status_solicitacao',
    ];

    /** Tipos com preço: devolvem também { valores: {nome: valor} }. */
    private const COM_PRECO = ['tipos_consulta', 'produtos'];

    /**
     * Itens que o sistema usa pelo texto exato ("Crédito" liga as parcelas): dá para acrescentar
     * formas e status novos, mas não apagar nem renomear estes.
     */
    private const PROTEGIDOS = [
        'formas_pagamento' => ['Pix Maquineta', 'Pix PJ', 'Crédito', 'Débito', 'Dinheiro', 'Transferência', 'Boleto'],
        'status_solicitacao' => ['Aguardando aprovação', 'Aguardando honorários', 'Autorizado parcialmente', 'Aprovado', 'Negado'],
    ];

    /** Catálogos que as telas de lançamento cadastram na hora, sem a engrenagem: tipo => telas que podem. */
    private const CADASTRO_NA_TELA = [
        'procedimentos' => ['operacao.pinhabel_agenda_cirurgica.view'],
        'produtos' => ['operacao.pinhabel_venda_produto.view'],
        // Solicitar cirurgia (PB09): a consultora cadastra e remove convênio na própria tela.
        'convenios' => ['operacao.pinhabel_painel_cirurgico.view', 'operacao.pinhabel_solicitacao_cirurgica.view'],
    ];

    public function __construct(private AuditLogger $audit, private AccessResolver $access) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarCatalogo(array $dados): array
    {
        $tipo = $this->texto($dados, 'tipo', 60) ?? '';

        if ($tipo === 'hospitais') {
            return ['ok' => true, 'itens' => $this->nomes(Hospital::query()->orderBy('nome')->pluck('nome'))];
        }
        if ($tipo === 'emails_agenda') {
            $itens = EmailAgenda::query()->orderBy('email')->get()
                ->filter(fn (EmailAgenda $e): bool => $e->ativo)
                ->map(fn (EmailAgenda $e): string => mb_strtolower(trim($e->email)))
                ->filter(fn (string $e): bool => str_contains($e, '@'))->values()->all();

            return ['ok' => true, 'itens' => $itens];
        }
        if (! in_array($tipo, self::TIPOS, true)) {
            return ['ok' => true, 'itens' => []];
        }

        $itens = [];
        $valores = [];
        $numeracoes = [];
        foreach (Catalogo::query()->where('tipo', $tipo)->orderBy('nome')->get() as $c) {
            $nome = trim($c->nome);
            if ($nome === '') {
                continue;
            }
            $itens[] = $nome;
            if (in_array($tipo, self::COM_PRECO, true)) {
                $valores[$nome] = (float) ($c->valor ?? 0);
            }
            if ($tipo === 'produtos') {
                $numeracoes[$nome] = self::parseNumeracoes($c->numeracoes);
            }
        }
        $protegidos = array_values(array_filter($itens, fn (string $n): bool => self::protegido($tipo, $n)));

        return match (true) {
            $tipo === 'produtos' => ['ok' => true, 'itens' => $itens, 'valores' => (object) $valores, 'numeracoes' => (object) $numeracoes, 'protegidos' => $protegidos],
            in_array($tipo, self::COM_PRECO, true) => ['ok' => true, 'itens' => $itens, 'valores' => (object) $valores, 'protegidos' => $protegidos],
            default => ['ok' => true, 'itens' => $itens, 'protegidos' => $protegidos],
        };
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function catalogoAdicionarItem(array $dados): array
    {
        $tipo = $this->texto($dados, 'tipo', 60);
        // A tela do Estoque manda "nome"; no legado isso dava "tipo e item obrigatórios" (PB05).
        $item = $this->texto($dados, 'item') ?? $this->texto($dados, 'nome');
        if ($tipo === null || $item === null) {
            throw new AcaoRecusada('tipo e item obrigatórios');
        }
        $this->exigeCadastro($tipo);

        if ($tipo === 'hospitais') {
            if ($this->acha(Hospital::query()->get(), $item) !== null) {
                throw new AcaoRecusada('item já existe');
            }
            Hospital::query()->create(['nome' => $item, 'endereco' => $this->texto($dados, 'endereco', 500)]);
        } else {
            $this->tipoValido($tipo);
            if ($this->acha(Catalogo::query()->where('tipo', $tipo)->get(), $item) !== null) {
                throw new AcaoRecusada('item já existe');
            }
            $linha = ['tipo' => $tipo, 'nome' => $item];
            if (in_array($tipo, self::COM_PRECO, true) && isset($dados['valor'])) {
                $linha['valor'] = $this->numero($dados['valor']);
            }
            Catalogo::query()->create($linha);
        }
        $this->audit->record('operacao_pinhabel.catalogo.adicionado', after: ['tipo' => $tipo, 'item' => $item]);

        return ['ok' => true, 'adicionado' => $item];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function catalogoRemoverItem(array $dados): array
    {
        $tipo = $this->texto($dados, 'tipo', 60);
        $item = $this->texto($dados, 'item');
        if ($tipo === null || $item === null) {
            throw new AcaoRecusada('tipo e item obrigatórios');
        }
        $this->exigeCadastro($tipo);
        if (self::protegido($tipo, $item)) {
            throw new AcaoRecusada('Esse item é usado pelo sistema e não pode ser excluído.');
        }

        if ($tipo !== 'hospitais') {
            $this->tipoValido($tipo);
        }
        $alvo = $this->acha($tipo === 'hospitais' ? Hospital::query()->get() : Catalogo::query()->where('tipo', $tipo)->get(), $item)
            ?? throw new AcaoRecusada('item não encontrado');
        $alvo->delete();
        $this->audit->record('operacao_pinhabel.catalogo.removido', after: ['tipo' => $tipo, 'item' => $item]);

        return ['ok' => true, 'removido' => $item];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function catalogoRenomearItem(array $dados): array
    {
        $tipo = $this->texto($dados, 'tipo', 60);
        $de = $this->texto($dados, 'de');
        $para = $this->texto($dados, 'para');
        if ($tipo === null || $de === null || $para === null) {
            throw new AcaoRecusada('tipo, de e para obrigatórios');
        }
        if (self::norm($de) === self::norm($para)) {
            return ['ok' => true, 'renomeado' => $para];
        }
        if (self::protegido($tipo, $de)) {
            throw new AcaoRecusada('Esse item é usado pelo sistema e não pode ser renomeado.');
        }

        if ($tipo !== 'hospitais') {
            $this->tipoValido($tipo);
        }
        $linhas = $tipo === 'hospitais' ? Hospital::query()->get() : Catalogo::query()->where('tipo', $tipo)->get();
        $alvo = $this->acha($linhas, $de) ?? throw new AcaoRecusada('item não encontrado');
        $outro = $this->acha($linhas, $para);
        if ($outro !== null && $outro->getKey() !== $alvo->getKey()) {
            throw new AcaoRecusada('já existe um item com esse nome');
        }
        $alvo->update(['nome' => $para]);
        $this->audit->record('operacao_pinhabel.catalogo.renomeado', after: ['tipo' => $tipo, 'de' => $de, 'para' => $para]);

        return ['ok' => true, 'renomeado' => $para];
    }

    /**
     * Preço e/ou tamanhos de um produto, direto nas Configurações.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function catalogoEditarProduto(array $dados): array
    {
        $nome = $this->texto($dados, 'nome') ?? $this->texto($dados, 'produto') ?? throw new AcaoRecusada('produto obrigatório');
        $alvo = $this->acha(Catalogo::query()->where('tipo', 'produtos')->get(), $nome)
            ?? throw new AcaoRecusada('produto não encontrado: '.$nome);

        $mudancas = [];
        if (isset($dados['valor']) && $dados['valor'] !== '') {
            $mudancas['valor'] = $this->numero($dados['valor']);
        }
        if (array_key_exists('numeracoes', $dados)) {
            $mudancas['numeracoes'] = implode(',', self::parseNumeracoes($dados['numeracoes']));
        }
        if ($mudancas === []) {
            return ['ok' => true, 'semMudanca' => true];
        }
        $alvo->update($mudancas);
        $this->audit->record('operacao_pinhabel.catalogo.produto_editado', after: ['produto' => $nome] + $mudancas);

        return ['ok' => true, 'produto' => $nome] + $mudancas;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarEmailsAgenda(array $dados): array
    {
        $emails = EmailAgenda::query()->orderBy('nome')->get()
            ->filter(fn (EmailAgenda $e): bool => self::emailValido(mb_strtolower(trim($e->email))))
            ->map(fn (EmailAgenda $e): array => ['nome' => trim((string) $e->nome), 'email' => mb_strtolower(trim($e->email)), 'ativo' => $e->ativo])
            ->values()->all();

        return ['emails' => $emails];
    }

    /**
     * Grava pelo e-mail: atualiza se já existe, senão cria.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function salvarEmailAgenda(array $dados): array
    {
        $email = mb_strtolower($this->texto($dados, 'email') ?? '');
        if (! self::emailValido($email)) {
            throw new AcaoRecusada('e-mail inválido');
        }
        $campos = ['nome' => $this->texto($dados, 'nome') ?? '', 'ativo' => ($dados['ativo'] ?? null) !== false];

        $existente = EmailAgenda::query()->where('email', $email)->first();
        if ($existente !== null) {
            $existente->update($campos);
            $this->audit->record('operacao_pinhabel.email_agenda.atualizado', after: ['email' => $email]);

            return ['ok' => true, 'atualizado' => true];
        }
        EmailAgenda::query()->create(['email' => $email] + $campos);
        $this->audit->record('operacao_pinhabel.email_agenda.criado', after: ['email' => $email]);

        return ['ok' => true, 'criado' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function removerEmailAgenda(array $dados): array
    {
        $email = mb_strtolower($this->texto($dados, 'email') ?? '');
        if ($email === '') {
            throw new AcaoRecusada('e-mail é obrigatório');
        }
        EmailAgenda::query()->where('email', $email)->delete();
        $this->audit->record('operacao_pinhabel.email_agenda.removido', after: ['email' => $email]);

        return ['ok' => true];
    }

    private static function protegido(string $tipo, string $nome): bool
    {
        foreach (self::PROTEGIDOS[$tipo] ?? [] as $p) {
            if (self::norm($p) === self::norm($nome)) {
                return true;
            }
        }

        return false;
    }

    private function tipoValido(string $tipo): void
    {
        if (! in_array($tipo, self::TIPOS, true)) {
            throw new AcaoRecusada('tipo desconhecido');
        }
    }

    /**
     * Item pelo nome, como o legado: sem espaços nas pontas e sem diferença de maiúscula.
     *
     * @template T of Catalogo|Hospital
     *
     * @param  iterable<T>  $linhas
     * @return T|null
     */
    private function acha(iterable $linhas, string $nome): ?Model
    {
        foreach ($linhas as $linha) {
            if (self::norm($linha->nome) === self::norm($nome)) {
                return $linha;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, mixed>  $nomes
     * @return list<string>
     */
    private function nomes(Collection $nomes): array
    {
        return $nomes->map(fn (mixed $n): string => trim(is_scalar($n) ? (string) $n : ''))->filter()->values()->all();
    }

    /**
     * Tamanhos guardados como texto "P,M,G" (ou JSON antigo): devolve a lista limpa.
     *
     * @return list<string>
     */
    private static function parseNumeracoes(mixed $valor): array
    {
        if (is_array($valor)) {
            return array_values(array_filter(array_map(fn (mixed $x): string => trim(is_scalar($x) ? (string) $x : ''), $valor), fn (string $x): bool => $x !== ''));
        }
        $texto = trim(is_scalar($valor) ? (string) $valor : '');
        if ($texto === '') {
            return [];
        }
        if ($texto[0] === '[') {
            $json = json_decode($texto, true);
            if (is_array($json)) {
                return self::parseNumeracoes($json);
            }
        }

        return array_values(array_filter(array_map('trim', explode(',', $texto)), fn (string $x): bool => $x !== ''));
    }

    private static function emailValido(string $email): bool
    {
        return preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $email) === 1;
    }

    /** Quem não gerencia a engrenagem só cadastra na hora o catálogo que a tela dela usa. */
    private function exigeCadastro(string $tipo): void
    {
        $user = Auth::user();
        $pode = $user instanceof User && ($this->access->allows($user, 'operacao.pinhabel_configuracoes.manage')
            || array_filter(self::CADASTRO_NA_TELA[$tipo] ?? [], fn (string $p): bool => $this->access->allows($user, $p)) !== []);
        if (! $pode) {
            throw new AcaoRecusada('Você não tem permissão para isso.', 403);
        }
    }
}

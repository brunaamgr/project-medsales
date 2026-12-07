<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\Paciente;
use App\Modules\Operacao\Pinhabel\Models\ParcelaCartao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Regras que as telas de lançamento da Pinhabel repetem (lib/agendamentos.mjs e lib/financeiro.mjs):
 * códigos sequenciais, nome do paciente, bloco de NF, formas de pagamento, entrada automática
 * e parcelas futuras do cartão. Usa o trait Dados.
 */
trait Registros
{
    /** Alfabeto da chave das entradas (sem caracteres ambíguos), como o gerarChave do legado. */
    private const ALFABETO_CHAVE = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * validarObrigatorios do legado: lista os campos ausentes ou vazios.
     *
     * @param  array<string, mixed>  $dados
     * @param  list<string>  $campos
     */
    private function exigir(array $dados, array $campos): void
    {
        $faltando = array_filter($campos, fn (string $c): bool => ! isset($dados[$c]) || $dados[$c] === '');
        if ($faltando !== []) {
            throw new AcaoRecusada('campos obrigatórios faltando: '.implode(', ', $faltando));
        }
    }

    /**
     * Prefixo + (maior número já usado + 1), com 4 dígitos; buracos na sequência ficam.
     *
     * @param  class-string<Model>  $modelo
     */
    private function proximoCodigo(string $modelo, string $prefixo): string
    {
        $maior = 0;
        foreach ($modelo::query()->where('codigo', 'like', $prefixo.'%')->lockForUpdate()->pluck('codigo') as $codigo) {
            if (is_string($codigo) && preg_match('/^'.$prefixo.'(\d+)$/i', trim($codigo), $m) === 1) {
                $maior = max($maior, (int) $m[1]);
            }
        }

        return $prefixo.str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Paciente cadastrada com o mesmo nome (sem diferenciar maiúscula), como o idPacienteDoNome do legado. */
    private function pacienteDoNome(string $nome): ?Paciente
    {
        $alvo = self::norm($nome);
        if ($alvo === '') {
            return null;
        }

        return Paciente::query()->where('nome_busca', Paciente::normalizarNome($nome))->orderBy('id')->get()
            ->first(fn (Paciente $p): bool => self::norm($p->nome_completo) === $alvo);
    }

    /**
     * Bloco NF do legado: só "Sim" leva status (Pendente, Emitida ou Enviada), valor e data de envio.
     *
     * @param  array<string, mixed>  $dados
     * @return array{nf_solicitada: string|null, status_nf: string|null, valor_nf: float|null, data_envio_nf: string|null}
     */
    private function nf(array $dados): array
    {
        $solicitada = self::norm($dados['nota_fiscal'] ?? null);
        if ($solicitada !== 'sim') {
            return ['nf_solicitada' => in_array($solicitada, ['não', 'nao'], true) ? 'Não' : null, 'status_nf' => null, 'valor_nf' => null, 'data_envio_nf' => null];
        }
        $status = $this->texto($dados, 'status_nf', 20);
        $status = in_array($status, ['Pendente', 'Emitida', 'Enviada'], true) ? $status : 'Pendente';
        $valor = $this->numeroBR($dados['valor_nf'] ?? null);

        return [
            'nf_solicitada' => 'Sim',
            'status_nf' => $status,
            'valor_nf' => $valor > 0 ? $valor : null,
            'data_envio_nf' => $status === 'Enviada' ? $this->data($dados['data_envio_nf'] ?? null) : null,
        ];
    }

    /**
     * Formas de pagamento (normalizarPagamentos do legado): a lista pagamentos{sufixo} ou a forma
     * única forma_pagamento{sufixo}; sem forma ou sem valor sai. Reserva usa "_reserva"; vendas, "".
     *
     * @param  array<string, mixed>  $dados
     * @return list<array{forma: string, valor: float, parcelas: int}>
     */
    private function pagamentos(array $dados, float $valorTotal, string $sufixo = '_reserva'): array
    {
        $lista = $dados['pagamentos'.$sufixo] ?? null;
        if (! is_array($lista) || $lista === []) {
            $lista = [['forma' => $dados['forma_pagamento'.$sufixo] ?? null, 'valor' => $valorTotal, 'parcelas' => $dados['parcelas'.$sufixo] ?? 1]];
        }
        if (count($lista) > 10) {
            throw new AcaoRecusada('formas de pagamento demais');
        }

        $saida = [];
        foreach ($lista as $p) {
            if (! is_array($p)) {
                continue;
            }
            /** @var array<string, mixed> $p */
            $forma = $this->texto($p, 'forma', 60);
            $valor = $this->numeroBR($p['valor'] ?? null);
            if ($forma !== null && $valor > 0) {
                $saida[] = ['forma' => $forma, 'valor' => $valor, 'parcelas' => max(1, min(48, $this->inteiro($p, 'parcelas', 1)))];
            }
        }

        return $saida;
    }

    /**
     * criarEntradaAuto do legado: uma linha no caixa, com chave nova (ou a informada).
     *
     * @param  array{chave?: string, id_paciente: string|null, id_referencia: string|null, data: string, paciente: string, forma: string, parcelas: int, valor: float, tipo: string, tipo_lancamento: string, origem: string|null}  $e
     */
    private function lancarEntrada(array $e): Entrada
    {
        return Entrada::query()->create([
            'chave' => $e['chave'] ?? $this->novaChave(),
            'id_paciente' => $e['id_paciente'],
            'id_referencia' => $e['id_referencia'],
            'data' => $e['data'],
            'paciente' => $e['paciente'],
            'origem' => $e['origem'],
            'forma_pagamento' => $e['forma'],
            'parcelas' => $e['parcelas'],
            'valor' => $e['valor'],
            'tipo' => $e['tipo'],
            'tipo_lancamento' => $e['tipo_lancamento'],
        ]);
    }

    /**
     * gerarParcelasCartao_ do legado: crédito (ou cartão) em 2x ou mais vira N parcelas futuras,
     * divisão igual com os centavos que sobram na última; a parcela k cai k meses depois do
     * lançamento, no mesmo dia (31/01 + 1 mês = 03/03, como o Date do JavaScript).
     */
    private function gerarParcelasCartao(Entrada $entrada): int
    {
        $forma = self::norm($entrada->forma_pagamento);
        $ehCartao = array_filter(['crédito', 'credito', 'cartão', 'cartao'], fn (string $t): bool => str_contains($forma, $t)) !== [];
        $n = $entrada->parcelas;
        $totalCentavos = (int) round((float) $entrada->valor * 100);
        if (! $ehCartao || $n < 2 || $totalCentavos <= 0) {
            return 0;
        }

        $base = $entrada->data ?? Carbon::parse(self::hoje());
        $parcela = intdiv($totalCentavos, $n);
        for ($k = 1; $k <= $n; $k++) {
            $centavos = $k === $n ? $totalCentavos - $parcela * ($n - 1) : $parcela;
            ParcelaCartao::query()->create([
                'chave' => $entrada->chave,
                'id_paciente' => $entrada->id_paciente,
                'id_cirurgia' => $entrada->id_referencia,
                'data' => Carbon::create($base->year, $base->month, 1)?->addMonthsNoOverflow($k)->addDays($base->day - 1)->toDateString(),
                'paciente' => $entrada->paciente,
                'valor_parcela' => $centavos / 100,
                'parcelas' => $n,
            ]);
        }

        return $n;
    }

    /**
     * K-XXXXXXXX ainda não usada pelo cliente na tabela (entradas, por padrão).
     *
     * @param  class-string<Model>  $modelo
     */
    private function novaChave(string $modelo = Entrada::class): string
    {
        do {
            $chave = 'K-';
            for ($i = 0; $i < 8; $i++) {
                $chave .= self::ALFABETO_CHAVE[random_int(0, strlen(self::ALFABETO_CHAVE) - 1)];
            }
        } while ($modelo::query()->where('chave', $chave)->exists());

        return $chave;
    }

    /**
     * nomeOrNull do legado para consultas, cirurgias e entradas: maiúscula no começo de cada
     * palavra (também depois de hífen), o resto minúsculo. Diferente do cadastro de paciente,
     * não deixa "de/da/do" em minúscula: em produção é assim.
     */
    public static function nomeLegado(string $nome): string
    {
        $limpo = trim((string) preg_replace('/\s+/u', ' ', $nome));
        if ($limpo === '') {
            return '';
        }

        return implode(' ', array_map(
            fn (string $palavra): string => implode('-', array_map(
                fn (string $seg): string => $seg === '' ? '' : mb_strtoupper(mb_substr($seg, 0, 1)).mb_strtolower(mb_substr($seg, 1)),
                explode('-', $palavra),
            )),
            explode(' ', $limpo),
        ));
    }
}

<?php

namespace App\Modules\PainelControle\Trafego;

use App\Modules\PainelControle\FalhaLeitura;
use App\Modules\PainelControle\Models\LeituraAds;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Lê a planilha que o script do Google Ads preenche todo dia (GE2, ADR 0022), com as regras do /api/google-ads do
 * legado: aba "meses" (mes, investimento, impressoes, cliques) e aba "termos_pesquisa" (termo, cliques, impressoes, ctr).
 * O acesso pedido ao Google é só de leitura. Se a leitura falhar, os números que já estavam aqui ficam.
 */
final readonly class GoogleAds
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const ESCOPO = 'https://www.googleapis.com/auth/spreadsheets.readonly';

    private const NOMES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    /** @return int meses lidos */
    public function sincronizar(ContaGoogle $conta): int
    {
        $leitura = LeituraAds::query()->firstOrNew();
        try {
            $token = $this->token($conta);
            $meses = $this->meses($this->aba($conta, $token, 'meses!A:F'));
            if ($meses === []) {
                throw new FalhaLeitura('A aba "meses" da planilha veio vazia; os números que já estavam no sistema foram mantidos.');
            }
            $termos = $this->termos($this->aba($conta, $token, 'termos_pesquisa!A:D'));
        } catch (FalhaLeitura $e) {
            $leitura->forceFill(['erro' => $e->getMessage()])->save();

            throw $e;
        }
        $leitura->forceFill(['meses' => $meses, 'termos' => $termos, 'lido_em' => now(), 'erro' => null])->save();

        return count($meses);
    }

    /**
     * @param  list<array<string, string>>  $linhas
     * @return list<array{mes: string, nome: string, investimento: float, impressoes: int, cliques: int}>
     */
    private function meses(array $linhas): array
    {
        $meses = [];
        foreach ($linhas as $l) {
            if (preg_match('/\A(\d{4})-(0[1-9]|1[0-2])\z/', trim($l['mes'] ?? ''), $m) !== 1) {
                continue;
            }
            $meses[] = [
                'mes' => $m[0],
                'nome' => self::NOMES[(int) $m[2] - 1].'/'.$m[1],
                'investimento' => self::decimal($l['investimento'] ?? ''),
                'impressoes' => self::inteiro($l['impressoes'] ?? ''),
                'cliques' => self::inteiro($l['cliques'] ?? ''),
            ];
        }

        return $meses;
    }

    /**
     * @param  list<array<string, string>>  $linhas
     * @return list<array{termo: string, cliques: int, impressoes: int, ctr: float}>
     */
    private function termos(array $linhas): array
    {
        $termos = [];
        foreach ($linhas as $l) {
            $termo = trim($l['termo'] ?? '');
            if ($termo !== '') {
                $termos[] = ['termo' => mb_substr($termo, 0, 255), 'cliques' => self::inteiro($l['cliques'] ?? ''), 'impressoes' => self::inteiro($l['impressoes'] ?? ''), 'ctr' => self::decimal($l['ctr'] ?? '')];
            }
        }

        return $termos;
    }

    /**
     * Linhas da aba, com os nomes da primeira linha como chave.
     *
     * @return list<array<string, string>>
     */
    private function aba(ContaGoogle $conta, string $token, string $faixa): array
    {
        $dados = $this->pedir(
            fn (PendingRequest $http) => $http->withToken($token)->get("https://sheets.googleapis.com/v4/spreadsheets/{$conta->planilha}/values/".rawurlencode($faixa)),
            [
                400 => 'A planilha não tem a aba "'.strtok($faixa, '!').'".',
                403 => "O Google negou o acesso. Compartilhe a planilha com {$conta->email} e confira se a Google Sheets API está ativa.",
                404 => 'O Google não encontrou essa planilha.',
            ],
        );
        $linhas = is_array($dados['values'] ?? null) ? array_values(array_filter($dados['values'], is_array(...))) : [];
        $nomes = array_map(self::texto(...), array_values(array_shift($linhas) ?? []));

        return array_map(function (array $linha) use ($nomes): array {
            $campos = [];
            foreach ($nomes as $i => $nome) {
                $campos[$nome] = self::texto($linha[$i] ?? null);
            }

            return $campos;
        }, $linhas);
    }

    /** Troca a chave da conta de serviço por um acesso de 1 hora (JWT assinado, sem pacote externo). */
    private function token(ContaGoogle $conta): string
    {
        $agora = now()->getTimestamp();
        $corpo = self::base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'
            .self::base64url((string) json_encode(['iss' => $conta->email, 'scope' => self::ESCOPO, 'aud' => self::TOKEN_URL, 'iat' => $agora, 'exp' => $agora + 3600]));
        $chave = openssl_pkey_get_private($conta->chave);
        if ($chave === false || ! openssl_sign($corpo, $assinatura, $chave, OPENSSL_ALGO_SHA256)) {
            throw new FalhaLeitura('A chave da conta de serviço do Google não é válida.');
        }
        $recusada = 'O Google recusou a chave da conta de serviço.';
        $dados = $this->pedir(fn (PendingRequest $http) => $http->asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $corpo.'.'.self::base64url($assinatura),
        ]), [400 => $recusada, 401 => $recusada]);

        return is_string($dados['access_token'] ?? null) ? $dados['access_token'] : throw new FalhaLeitura($recusada);
    }

    /**
     * @param  callable(PendingRequest): Response  $pedido
     * @param  array<int, string>  $erros
     * @return array<array-key, mixed>
     */
    private function pedir(callable $pedido, array $erros): array
    {
        try {
            $r = $pedido(Http::acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(30));
        } catch (ConnectionException) {
            throw new FalhaLeitura('O Google não respondeu.');
        }
        $dados = $r->status() === 200 ? $r->json() : null;
        if (! is_array($dados)) {
            throw new FalhaLeitura($erros[$r->status()] ?? 'O Google respondeu de um jeito inesperado ('.$r->status().').');
        }

        return $dados;
    }

    private static function base64url(string $dados): string
    {
        return rtrim(strtr(base64_encode($dados), '+/', '-_'), '=');
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }

    /** "1500.5", "1500,5" ou "1.500,50". */
    private static function decimal(string $valor): float
    {
        $valor = trim($valor);
        if (str_contains($valor, ',')) {
            $valor = str_replace(',', '.', str_replace('.', '', $valor));
        }

        return is_numeric($valor) ? (float) $valor : 0.0;
    }

    /** "1349" ou "1.349": contagem nunca tem casa decimal. */
    private static function inteiro(string $valor): int
    {
        return (int) preg_replace('/\D/', '', $valor);
    }
}

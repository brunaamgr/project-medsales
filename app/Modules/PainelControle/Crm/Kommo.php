<?php

namespace App\Modules\PainelControle\Crm;

use App\Modules\PainelControle\FalhaLeitura;
use App\Modules\PainelControle\Models\Lead;
use App\Modules\PainelControle\Models\LeituraCrm;
use App\Shared\Support\Transaction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Lê os leads do Kommo e deixa a tabela do cliente atual igual à conta (ADR 0022), com as regras do kommo-sync do
 * legado. Só faz GET: nada é gravado no Kommo. Se qualquer página falhar, os leads que já estavam aqui ficam.
 */
final readonly class Kommo
{
    private const POR_PAGINA = 250;

    /** Limites de páginas do legado: 50 mil leads e 15 mil mudanças de etapa. */
    private const MAX_LEADS = 200;

    private const MAX_EVENTOS = 60;

    private const DIAS_DE_EVENTOS = 180;

    /** Confere a conta e o token com uma leitura pequena. */
    public function conferir(Conexao $conexao): void
    {
        $this->funis($conexao);
    }

    /** @return int leads lidos */
    public function sincronizar(Conexao $conexao): int
    {
        try {
            [$funis, $etapas, $ordem] = $this->funis($conexao);
            $leads = $this->leads($conexao, $funis, $etapas);
            if ($leads === []) {
                throw new FalhaLeitura('O Kommo não devolveu nenhum lead; os que já estavam no sistema foram mantidos.');
            }
            $agendados = $this->agendamentosPelaEtapa($conexao);
            foreach ($leads as $id => $lead) {
                $leads[$id]['data_agendamento'] = $lead['data_agendamento'] ?? $agendados[$id] ?? null;
            }
            Transaction::run(fn () => $this->gravar($leads, $ordem));
        } catch (FalhaLeitura $e) {
            LeituraCrm::query()->firstOrNew()->forceFill(['erro' => $e->getMessage()])->save();

            throw $e;
        }

        return count($leads);
    }

    /**
     * @param  array<int, array<string, mixed>>  $leads
     * @param  array<string, list<string>>  $ordem
     */
    private function gravar(array $leads, array $ordem): void
    {
        $atuais = Lead::query()->get()->keyBy('kommo_id');
        foreach ($leads as $id => $campos) {
            // save() só vai ao banco quando algo mudou.
            ($atuais->get($id) ?? new Lead(['kommo_id' => $id]))->fill($campos)->save();
        }
        // Apagado no Kommo sai daqui também.
        $atuais->reject(fn (Lead $l): bool => isset($leads[$l->kommo_id]))->each(fn (Lead $l) => $l->delete());
        LeituraCrm::query()->firstOrNew()->forceFill(['funis_etapas' => $ordem, 'lido_em' => now(), 'erro' => null])->save();
    }

    /** @return array{array<int, string>, array<int, array<int, string>>, array<string, list<string>>} */
    private function funis(Conexao $conexao): array
    {
        $nomes = $etapas = $ordem = [];
        foreach (self::lista($this->ler($conexao, 'leads/pipelines'), '_embedded.pipelines') as $funil) {
            $id = (int) ($funil['id'] ?? 0);
            $nome = self::texto($funil['name'] ?? null) ?? '';
            $lista = self::lista($funil, '_embedded.statuses');
            usort($lista, fn (array $a, array $b): int => (int) ($a['sort'] ?? 0) <=> (int) ($b['sort'] ?? 0));
            $nomes[$id] = $nome;
            $ordem[$nome] = [];
            foreach ($lista as $etapa) {
                // "Venda ganha" e "Venda perdida" têm o mesmo código em todos os funis: a etapa é lida dentro do funil.
                $etapas[$id][(int) ($etapa['id'] ?? 0)] = $ordem[$nome][] = self::texto($etapa['name'] ?? null) ?? '';
            }
        }

        return [$nomes, $etapas, $ordem];
    }

    /**
     * @param  array<int, string>  $funis
     * @param  array<int, array<int, string>>  $etapas
     * @return array<int, array<string, mixed>>
     */
    private function leads(Conexao $conexao, array $funis, array $etapas): array
    {
        $leads = [];
        foreach ($this->paginas($conexao, 'leads', self::MAX_LEADS) as $l) {
            $funil = (int) ($l['pipeline_id'] ?? 0);
            $site = mb_strtolower(trim((string) self::texto($this->campo($l, $conexao->codigos['campo_site'] ?? null))));
            $tags = array_map(fn (array $t): ?string => self::texto($t['name'] ?? null), self::lista($l, '_embedded.tags'));
            $leads[(int) ($l['id'] ?? 0)] = [
                'funil' => $funis[$funil] ?? null,
                'etapa' => $etapas[$funil][(int) ($l['status_id'] ?? 0)] ?? null,
                'site_sim' => match ($site) {
                    'sim' => true,
                    'nao', 'não' => false,
                    default => null,
                },
                'tags' => array_values(array_filter($tags, fn (?string $t): bool => $t !== null)),
                'data_criada' => self::data($l['created_at'] ?? null),
                'data_modificada' => self::data($l['updated_at'] ?? null),
                'data_agendamento' => self::data($this->campo($l, $conexao->codigos['campo_agendamento'] ?? null)),
            ];
        }
        unset($leads[0]);

        return $leads;
    }

    /**
     * Para o lead sem o campo "Data do agendamento": a última vez que ele entrou na etapa "Consulta agendada".
     *
     * @return array<int, Carbon>
     */
    private function agendamentosPelaEtapa(Conexao $conexao): array
    {
        $etapa = $conexao->codigos['etapa_agendada'] ?? null;
        if ($etapa === null) {
            return [];
        }
        $filtro = ['filter' => ['type' => 'lead_status_changed', 'created_at' => ['from' => now()->subDays(self::DIAS_DE_EVENTOS)->getTimestamp(), 'to' => now()->getTimestamp()]]];
        $datas = [];
        foreach ($this->paginas($conexao, 'events', self::MAX_EVENTOS, $filtro) as $evento) {
            $depois = $evento['value_after'] ?? null;
            if ((int) (data_get($depois, '0.lead_status.id') ?? data_get($depois, 'lead_status.id') ?? 0) !== $etapa) {
                continue;
            }
            $lead = (int) ($evento['entity_id'] ?? 0);
            $data = self::data($evento['created_at'] ?? null);
            if ($data !== null && (! isset($datas[$lead]) || $datas[$lead]->lt($data))) {
                $datas[$lead] = $data;
            }
        }

        return $datas;
    }

    /**
     * Todas as linhas de "leads" ou "events", página por página.
     *
     * @param  array<string, mixed>  $filtro
     * @return iterable<array<string, mixed>>
     */
    private function paginas(Conexao $conexao, string $caminho, int $max, array $filtro = []): iterable
    {
        for ($pagina = 1; $pagina <= $max; $pagina++) {
            $resposta = $this->ler($conexao, $caminho, $filtro + ['limit' => self::POR_PAGINA, 'page' => $pagina]);
            yield from self::lista($resposta, "_embedded.{$caminho}");
            if (data_get($resposta, '_links.next') === null) {
                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $parametros
     * @return array<string, mixed>
     */
    private function ler(Conexao $conexao, string $caminho, array $parametros = []): array
    {
        $deNovo = fn (Throwable $e): bool => $e instanceof ConnectionException
            || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError()));
        try {
            $r = Http::withToken($conexao->token)->acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(30)
                ->retry([1000, 3000], when: $deNovo, throw: false)
                ->get("https://{$conexao->conta}.kommo.com/api/v4/{$caminho}", $parametros);
        } catch (ConnectionException) {
            throw new FalhaLeitura('O Kommo não respondeu.');
        }
        // 204: a lista acabou.
        if ($r->status() === 204) {
            return [];
        }
        $dados = $r->status() === 200 ? $r->json() : null;
        if (! is_array($dados)) {
            throw new FalhaLeitura(match ($r->status()) {
                401, 403 => 'O Kommo recusou o token.',
                404 => 'O Kommo não encontrou essa conta.',
                429 => 'O Kommo pediu para esperar (muitas leituras seguidas).',
                default => 'O Kommo respondeu de um jeito inesperado ('.$r->status().').',
            });
        }

        return $dados;
    }

    /** @param array<string, mixed> $lead */
    private function campo(array $lead, ?int $codigo): mixed
    {
        if ($codigo === null) {
            return null;
        }
        foreach (self::lista($lead, 'custom_fields_values') as $campo) {
            if ((int) ($campo['field_id'] ?? 0) === $codigo) {
                return data_get($campo, 'values.0.value');
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    private static function lista(array $dados, string $caminho): array
    {
        $lista = data_get($dados, $caminho);

        return is_array($lista) ? array_values(array_filter($lista, is_array(...))) : [];
    }

    private static function texto(mixed $valor): ?string
    {
        return is_scalar($valor) ? mb_substr((string) $valor, 0, 255) : null;
    }

    private static function data(mixed $segundos): ?Carbon
    {
        return is_int($segundos) && $segundos > 0 ? Carbon::createFromTimestamp($segundos, config()->string('app.timezone')) : null;
    }
}

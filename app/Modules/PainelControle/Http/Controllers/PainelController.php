<?php

namespace App\Modules\PainelControle\Http\Controllers;

use App\Core\Permissions\AccessResolver;
use App\Core\Users\Models\User;
use App\Modules\Operacao\Pinhabel\Legado\Acoes\PainelCentral;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\Entrada;
use App\Modules\Operacao\Pinhabel\Models\FechamentoCirurgia;
use App\Modules\Operacao\Pinhabel\Models\Saida;
use App\Modules\Operacao\Pinhabel\Models\VendaProduto;
use App\Modules\PainelControle\Models\Lead;
use App\Modules\PainelControle\Models\LeituraAds;
use App\Modules\PainelControle\Models\LeituraCrm;
use App\Shared\Legado\PaginaCopiada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Painel de Controle (ADR 0021). As contas são das telas, como em produção; aqui saem só os campos que elas usam,
 * lidos da Operação · linha Pinhabel e, no CRM, dos leads do Kommo (ADR 0022). O nome do paciente sai apenas nas duas listas que o mostram.
 */
final readonly class PainelController
{
    public const TELAS = ['visao-geral', 'trafego', 'organico', 'crm', 'agendamentos', 'calendario', 'financeiro'];

    public function __construct(private PaginaCopiada $pagina, private PainelCentral $painel, private AccessResolver $access) {}

    public function pagina(): Response
    {
        $user = Auth::user();

        return $this->pagina->servir(__DIR__.'/../../Paginas/painel.html', [
            'telasUrl' => route('painelcontrole.pagina', absolute: false).'/tela/',
            // Aba Bonificações: é o Painel Comercial, para quem pode abri-lo.
            'comercialUrl' => $user instanceof User && $this->access->allows($user, 'painelcomercial.painel.manage') ? route('painelcomercial.pagina', absolute: false) : null,
        ], ['--gold' => 'cor', '--gold-light' => 'clara', '--gold-dark' => 'escura', '--white' => 'escura', '--card-border' => 'borda', '--card-bg' => 'suave']);
    }

    public function tela(string $tela): Response
    {
        return $this->pagina->servir(__DIR__."/../../Paginas/{$tela}.html", [
            'dadosUrl' => route('painelcontrole.pagina', absolute: false).'/dados/',
        ], ['--gold' => 'cor', '--gold-light' => 'clara', '--gold-dark' => 'escura', '--white' => 'escura', '--card-border' => 'borda', '--card-bg' => 'suave'], embutir: true);
    }

    public function fechamentos(): JsonResponse
    {
        /** @var list<array<string, mixed>> $controle */
        $controle = $this->painel->listarControlePagamentos()['itens'];

        return $this->responder([
            'cirurgias' => FechamentoCirurgia::query()->orderBy('id')->get()->map(fn (FechamentoCirurgia $f): array => [
                'id_cirurgia' => $f->codigo,
                'valor' => (float) $f->valor,
                'data_fechamento' => (string) $f->data_fechamento?->toDateString(),
                // Campo de texto na origem ("a definir"): as contas do painel só entendem data.
                'data_cirurgia' => self::data($f->data_cirurgia),
                'status' => $f->status,
            ])->all(),
            'entradas' => Entrada::query()->orderBy('data')->orderBy('id')->get()->map(fn (Entrada $e): array => [
                'data' => (string) $e->data?->toDateString(),
                'valor' => (float) $e->valor,
                'status' => $e->status,
                'id_cirurgia' => (string) $e->id_referencia,
                'forma_pagamento' => (string) $e->forma_pagamento,
            ])->all(),
            'saidas' => Saida::query()->orderBy('data')->orderBy('id')->get()->map(fn (Saida $s): array => [
                'data' => (string) $s->data?->toDateString(),
                'valor' => (float) $s->valor,
                'status' => $s->status,
                'subcategoria' => (string) $s->subcategoria,
                'descricao' => (string) $s->descricao,
                'forma_pagamento' => (string) $s->forma_pagamento,
            ])->all(),
            'controle_pagamentos' => self::campos($controle, ['id_cirurgia', 'valor_cirurgia', 'total_pago', 'total_aberto']),
        ]);
    }

    public function agendamentos(): JsonResponse
    {
        return $this->responder(['agendamentos' => self::campos($this->listaDeConsultas(), ['data_agendamento', 'data', 'valor_pago'])]);
    }

    /** Leads do Kommo (ADR 0022), no formato do /api/crm do legado e só com o que as telas usam. */
    public function crm(): JsonResponse
    {
        $leitura = LeituraCrm::query()->first();

        return $this->responder([
            'conectado' => $leitura?->lido_em !== null,
            'falhou' => $leitura?->erro !== null,
            'atualizado_em' => $leitura?->lido_em?->toIso8601ZuluString(),
            'funis_etapas' => (object) ($leitura->funis_etapas ?? []),
            'leads' => Lead::query()->orderByDesc('data_modificada')->orderBy('id')->get()->map(fn (Lead $l): array => [
                'funil' => $l->funil,
                'etapa' => $l->etapa,
                'data_criada' => $l->data_criada?->toIso8601ZuluString(),
                'data_modificada' => $l->data_modificada?->toIso8601ZuluString(),
                'data_agendamento' => $l->data_agendamento?->toIso8601ZuluString(),
            ])->all(),
        ]);
    }

    /** Google Ads por mês e, do Kommo, só os leads que vieram do site (GE2, ADR 0022). */
    public function trafego(): JsonResponse
    {
        $ads = LeituraAds::query()->first();

        return $this->responder([
            'conectado' => $ads?->lido_em !== null,
            'falhou' => $ads?->erro !== null,
            'atualizado_em' => $ads?->lido_em?->toIso8601ZuluString(),
            'crm_conectado' => LeituraCrm::query()->whereNotNull('lido_em')->exists(),
            'meses' => $ads->meses ?? [],
            'termos_pesquisa' => $ads->termos ?? [],
            'leads' => Lead::query()->where('site_sim', true)->orderBy('id')->get()->map(fn (Lead $l): array => [
                'funil' => $l->funil,
                'etapa' => $l->etapa,
                'tags' => $l->tags,
                'data_criada' => $l->data_criada?->toIso8601ZuluString(),
                'data_agendamento' => $l->data_agendamento?->toIso8601ZuluString(),
            ])->all(),
        ]);
    }

    public function calendario(): JsonResponse
    {
        return $this->responder(['cirurgias' => AgendaCirurgica::query()->whereNotNull('data')->orderBy('data')->get()
            ->filter(fn (AgendaCirurgica $a): bool => ! str_starts_with(mb_strtolower($a->status), 'cancel'))
            ->map(fn (AgendaCirurgica $a): array => [
                'data' => (string) $a->data?->toDateString(),
                'horario' => (string) $a->horario,
                'paciente' => $a->paciente,
                'hospital' => (string) $a->hospital,
                'procedimento' => (string) $a->procedimento,
                'convenio' => (string) $a->convenio,
            ])->values()->all()]);
    }

    public function consultas(): JsonResponse
    {
        return $this->responder(['itens' => self::campos($this->listaDeConsultas(), [
            'id_consulta', 'paciente', 'data', 'consultora', 'medico', 'tipo_consulta', 'local', 'status', 'valor_consulta', 'valor_pago', 'valor_aberto',
        ])]);
    }

    public function consulta(string $codigo): JsonResponse
    {
        /** @var list<array<string, mixed>> $itens */
        $itens = $this->painel->financeiroDaReferencia(['id_referencia' => $codigo])['itens'];

        return $this->responder(['itens' => self::campos($itens, ['data', 'valor', 'origem', 'forma_pagamento', 'tipo', 'tipo_lancamento'])]);
    }

    public function produtos(): JsonResponse
    {
        return $this->responder(['produtos' => VendaProduto::query()->orderBy('data')->get()
            ->filter(fn (VendaProduto $v): bool => ! str_starts_with(mb_strtolower($v->status), 'cancel'))
            ->map(fn (VendaProduto $v): array => ['data' => (string) $v->data?->toDateString(), 'valor' => (float) $v->valor])->values()->all()]);
    }

    /** @return list<array<string, mixed>> */
    private function listaDeConsultas(): array
    {
        /** @var list<array<string, mixed>> */
        return $this->painel->listarControlePagamentosConsultas()['itens'];
    }

    /** @param array<string, mixed> $dados */
    private function responder(array $dados): JsonResponse
    {
        return response()->json(['ok' => true, 'gerado_em' => now(config()->string('app.display_timezone'))->format('d/m/Y H:i')] + $dados)->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<string>  $campos
     * @return list<array<string, mixed>>
     */
    private static function campos(array $linhas, array $campos): array
    {
        return array_map(fn (array $l): array => array_intersect_key($l, array_flip($campos)), $linhas);
    }

    private static function data(?string $valor): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}/', trim((string) $valor), $m) === 1 ? $m[0] : '';
    }
}

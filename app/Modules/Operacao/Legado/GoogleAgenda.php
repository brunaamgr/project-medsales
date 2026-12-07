<?php

namespace App\Modules\Operacao\Legado;

use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Models\Legado\Configuracao;
use App\Modules\Operacao\Models\Legado\Consulta;
use App\Modules\Operacao\Models\Legado\GoogleFila;
use App\Shared\Support\Transaction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Agenda do Google (MC11, ADR 0012): o SaaS chama o script do Google (Apps Script) da clínica, como a
 * ponte do legado fazia. Endereço e chave ficam no cadastro do cliente, chave criptografada, e só a
 * plataforma edita. Sem endereço ou sem e-mails na aba Agenda, nada sai do sistema.
 */
final readonly class GoogleAgenda
{
    private const CHAVE = 'operacao_google';

    public function __construct(private TenantContext $context) {}

    /** @return array{url: string, token: string}|null */
    public static function config(Tenant $tenant): ?array
    {
        $raw = is_array($tenant->settings) ? ($tenant->settings[self::CHAVE] ?? null) : null;
        if (! is_array($raw) || ! is_string($raw['url'] ?? null) || ! is_string($raw['token'] ?? null)) {
            return null;
        }
        try {
            return ['url' => $raw['url'], 'token' => Crypt::decryptString($raw['token'])];
        } catch (Throwable) {
            return null;
        }
    }

    /** Endereço do script, para mostrar na plataforma (a chave nunca volta para a tela). */
    public static function url(Tenant $tenant): ?string
    {
        $raw = is_array($tenant->settings) ? ($tenant->settings[self::CHAVE] ?? null) : null;

        return is_array($raw) && is_string($raw['url'] ?? null) ? $raw['url'] : null;
    }

    /** Grava (ou apaga, com url null) o endereço e a chave. Chave null mantém a atual. */
    public static function salvar(Tenant $tenant, ?string $url, ?string $token): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        if ($url === null) {
            unset($settings[self::CHAVE]);
        } else {
            $atual = is_array($settings[self::CHAVE] ?? null) ? $settings[self::CHAVE] : [];
            $settings[self::CHAVE] = ['url' => $url, 'token' => $token !== null ? Crypt::encryptString($token) : ($atual['token'] ?? null)];
        }
        $tenant->forceFill(['settings' => $settings])->save();
    }

    /** E-mails da aba Agenda (engrenagem), quando o cliente tem o script configurado. */
    public function convidados(): ?string
    {
        $tenant = $this->context->current();
        if ($tenant === null || self::config($tenant) === null) {
            return null;
        }
        $emails = Configuracao::query()->where('chave', 'agenda_emails')->value('valor');

        return is_string($emails) && trim($emails) !== '' ? trim($emails) : null;
    }

    /** Consulta nova com convidados: cria o evento depois de gravada; se falhar, fica na fila. */
    public function aoCriar(Consulta $consulta): void
    {
        if (($consulta->getAttribute('convidados') ?? '') === '') {
            return;
        }
        $item = GoogleFila::query()->create(['op' => 'criar', 'consulta_id' => $consulta->id]);
        Transaction::afterCommit(function () use ($item): void {
            $this->processar($item);
        });
    }

    /** Consulta apagada que tinha evento: o evento sai da agenda. */
    public function aoApagar(Consulta $consulta): void
    {
        GoogleFila::query()->where('op', 'criar')->where('consulta_id', $consulta->id)->delete();
        $evento = $consulta->getAttribute('google_event_id');
        if (! is_string($evento) || $evento === '') {
            return;
        }
        $item = GoogleFila::query()->create(['op' => 'excluir', 'event_id' => $evento]);
        Transaction::afterCommit(function () use ($item): void {
            $this->processar($item);
        });
    }

    /** Tenta um envio. Sucesso tira da fila; falha soma a tentativa e guarda o motivo (sem dados da paciente). */
    public function processar(GoogleFila $item): bool
    {
        $tenant = $this->context->current();
        $config = $tenant !== null ? self::config($tenant) : null;
        if ($config === null) {
            return false;
        }

        try {
            if ($item->op === 'criar') {
                $consulta = Consulta::query()->find($item->consulta_id);
                if ($consulta === null) {
                    $item->delete();

                    return true;
                }
                $resposta = $this->chamar($config, [
                    'paciente' => $consulta->paciente ?? '',
                    'tipo' => $consulta->tipo_atendimento === 'Plano' ? 'Convênio' : ($consulta->tipo_atendimento ?? $consulta->tipo_consulta ?? ''),
                    'data' => $consulta->data_consulta ?? $consulta->data_agendamento ?? '',
                    'horario' => substr((string) $consulta->horario, 0, 5),
                    'horarioFim' => substr((string) $consulta->horario_fim, 0, 5),
                    'observacoes' => $consulta->observacao ?? '',
                    'local' => '',
                    'emails' => (string) $consulta->getAttribute('convidados'),
                ]);
                $consulta->forceFill(['google_event_id' => $resposta['eventId'] ?? null])->saveQuietly();
            } else {
                $this->chamar($config, ['op' => 'excluir', 'eventId' => $item->event_id]);
            }
            $item->delete();

            return true;
        } catch (Throwable $e) {
            $item->forceFill(['tentativas' => $item->tentativas + 1, 'ultimo_erro' => Str::limit($e->getMessage(), 250, '')])->save();
            Log::warning('Agenda do Google: envio falhou', ['op' => $item->op, 'fila' => $item->id, 'tentativas' => $item->tentativas]);

            return false;
        }
    }

    /**
     * @param  array{url: string, token: string}  $config
     * @param  array<string, mixed>  $corpo
     * @return array<string, mixed>
     */
    private function chamar(array $config, array $corpo): array
    {
        try {
            $r = Http::connectTimeout(3)->timeout(5)->acceptJson()->asJson()->post($config['url'], ['token' => $config['token']] + $corpo);
        } catch (ConnectionException) {
            throw new AcaoRecusada('sem resposta do Google');
        }
        $json = $r->json();
        if (! $r->successful() || ! is_array($json)) {
            throw new AcaoRecusada('resposta inválida do Google (HTTP '.$r->status().')');
        }
        if (($json['ok'] ?? false) !== true) {
            // O script responde "evento nao encontrado" quando ele já saiu da agenda: isso é sucesso para excluir.
            if (($corpo['op'] ?? null) === 'excluir' && ($json['motivo'] ?? '') === 'evento nao encontrado') {
                return $json;
            }
            throw new AcaoRecusada('Google recusou: '.(is_string($json['motivo'] ?? null) ? $json['motivo'] : 'sem motivo'));
        }

        return $json;
    }
}

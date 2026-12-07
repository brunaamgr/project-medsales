<?php

namespace App\Modules\Operacao\Pinhabel\Legado;

use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Modules\Operacao\Pinhabel\Models\AgendaCirurgica;
use App\Modules\Operacao\Pinhabel\Models\EmailAgenda;
use App\Modules\Operacao\Pinhabel\Models\GoogleFila;
use App\Modules\Operacao\Pinhabel\Models\Hospital;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Google Agenda da Pinhabel (PB11, ADR 0016), como o api/_calendar.mjs da ponte dela: o SaaS chama o
 * mini script do Google (Apps Script) da clínica com o mesmo formato (criar, mover, excluir).
 * Endereço e chave ficam no cadastro do cliente, a chave criptografada, e só a plataforma edita.
 *
 * As ações só deixam o envio na fila (dentro da transação); o Despachante envia logo depois de
 * gravar e põe o resultado na resposta, como o legado. O que falha fica na fila e o comando
 * operacao-pinhabel:google-reenviar tenta de novo. Falha do Google nunca impede a cirurgia.
 */
final readonly class GoogleAgenda
{
    private const CHAVE = 'operacao_pinhabel_google';

    /** Marca, no "calendar" da resposta, o envio que o Despachante faz depois de gravar. */
    public const PENDENTE = 'fila_google';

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

    /**
     * Agendamento novo com e-mails marcados na tela: cria o evento com convite.
     *
     * @param  list<string>  $emails
     * @return array<string, mixed>
     */
    public function criar(AgendaCirurgica $ag, array $emails): array
    {
        if (! $this->ligada()) {
            return self::desligada();
        }

        return $this->pendente(GoogleFila::query()->create(['op' => 'criar', 'agenda_id' => $ag->id, 'emails' => implode("\n", $emails)]));
    }

    /**
     * Agendamento editado: com evento, move; sem evento (agenda antiga ou criada sem e-mails),
     * cria um agora com os e-mails ativos da agenda, como o legado.
     *
     * @return array<string, mixed>
     */
    public function mover(AgendaCirurgica $ag): array
    {
        if (! $this->ligada()) {
            return self::desligada();
        }
        // Já há envio esperando para este agendamento: ele sai com os dados de agora.
        $aberto = GoogleFila::query()->where('agenda_id', $ag->id)->whereIn('op', ['criar', 'mover'])->orderBy('id')->first();
        if ($aberto !== null) {
            return $this->pendente($aberto);
        }
        if ((string) $ag->calendar_event_id !== '') {
            return $this->pendente(GoogleFila::query()->create(['op' => 'mover', 'agenda_id' => $ag->id, 'event_id' => $ag->calendar_event_id]));
        }
        $emails = $this->emailsAtivos();
        if ($emails === []) {
            return ['ok' => false, 'motivo' => 'sem eventId (agenda antiga) e sem emails ativos pra criar'];
        }

        // "mover" sem evento cria um (a resposta leva "criado", como no legado).
        return $this->pendente(GoogleFila::query()->create(['op' => 'mover', 'agenda_id' => $ag->id, 'emails' => implode("\n", $emails)]));
    }

    /**
     * Agendamento cancelado: o evento sai da agenda. Envio ainda não feito para ele é descartado.
     *
     * @return array<string, mixed>
     */
    public function excluir(AgendaCirurgica $ag): array
    {
        if (! $this->ligada()) {
            return self::desligada();
        }
        GoogleFila::query()->where('agenda_id', $ag->id)->whereIn('op', ['criar', 'mover'])->delete();
        if ((string) $ag->calendar_event_id === '') {
            return ['ok' => false, 'motivo' => 'sem eventId'];
        }

        return $this->pendente(GoogleFila::query()->create(['op' => 'excluir', 'agenda_id' => $ag->id, 'event_id' => $ag->calendar_event_id]));
    }

    /**
     * Depois de gravar (fora da transação): faz o envio marcado no "calendar" da resposta e põe o resultado no lugar.
     *
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    public function concluir(array $resultado): array
    {
        $calendar = $resultado['calendar'] ?? null;
        if (! is_array($calendar) || ! isset($calendar[self::PENDENTE])) {
            return $resultado;
        }
        $item = GoogleFila::query()->find($calendar[self::PENDENTE]);
        $resultado['calendar'] = $item === null ? ['ok' => true] : $this->processar($item);

        return $resultado;
    }

    /**
     * Tenta um envio. Sucesso tira da fila; falha soma a tentativa e guarda o motivo (sem dados da paciente).
     *
     * @return array<string, mixed>
     */
    public function processar(GoogleFila $item): array
    {
        $tenant = $this->context->current();
        $config = $tenant !== null ? self::config($tenant) : null;
        if ($config === null) {
            return self::desligada();
        }

        try {
            $resposta = match ($item->op) {
                'excluir' => $this->chamar($config, ['op' => 'excluir', 'eventId' => (string) $item->event_id]),
                default => $this->enviarAgenda($config, $item),
            };
            $item->delete();

            return $resposta;
        } catch (Throwable $e) {
            $motivo = $e instanceof AcaoRecusada ? $e->getMessage() : 'erro no envio';
            $item->forceFill(['tentativas' => $item->tentativas + 1, 'ultimo_erro' => Str::limit($motivo, 250, '')])->save();
            Log::warning('Google Agenda (Pinhabel): envio falhou', ['op' => $item->op, 'fila' => $item->id, 'tentativas' => $item->tentativas]);

            return ['ok' => false, 'motivo' => $motivo.' (nova tentativa automática em até 5 minutos)'];
        }
    }

    /**
     * Criar ou mover, com os dados do agendamento como estão agora.
     *
     * @param  array{url: string, token: string}  $config
     * @return array<string, mixed>
     */
    private function enviarAgenda(array $config, GoogleFila $item): array
    {
        $ag = $item->agenda_id === null ? null : AgendaCirurgica::query()->find($item->agenda_id);
        if ($ag === null || mb_strtolower($ag->status) === 'cancelada') {
            return ['ok' => false, 'motivo' => 'agendamento cancelado'];
        }

        $hospital = (string) $ag->hospital;
        $endereco = $hospital === '' ? '' : (string) Hospital::query()->where('nome', $hospital)->value('endereco');
        $data = (string) $ag->data?->toDateString();
        $horario = (string) $ag->horario;
        $procedimento = (string) $ag->procedimento;
        $descricao = (string) $ag->descricao;
        $observacoes = (string) $ag->observacoes;

        if ($item->op === 'mover' && (string) $ag->calendar_event_id !== '') {
            $partes = array_values(array_filter([
                $hospital !== '' ? 'Hospital: '.$hospital : '',
                $descricao,
                $observacoes !== '' ? 'Observações: '.$observacoes : '',
            ], fn (string $p): bool => $p !== ''));

            return $this->chamar($config, [
                'op' => 'mover',
                'eventId' => $ag->calendar_event_id,
                'data' => $data,
                'horario' => $horario,
                'titulo' => $procedimento !== '' ? $ag->paciente.' | '.$procedimento : $ag->paciente,
                'location' => $endereco !== '' ? $endereco : $hospital,
                'descricao' => implode("\n\n", $partes),
            ]);
        }
        if ((string) $ag->calendar_event_id !== '') {
            return ['ok' => true, 'eventId' => $ag->calendar_event_id];
        }

        $emails = $item->emails !== null ? array_values(array_filter(explode("\n", $item->emails))) : $this->emailsAtivos();
        $resposta = $this->chamar($config, [
            'paciente' => $ag->paciente,
            'procedimento' => $procedimento,
            'hospital' => $hospital,
            'endereco' => $endereco,
            'data' => $data,
            'horario' => $horario,
            'descricao' => $descricao,
            'observacoes' => $observacoes,
            'emails' => $emails,
        ]);
        if (is_string($resposta['eventId'] ?? null) && $resposta['eventId'] !== '') {
            $ag->forceFill(['calendar_event_id' => $resposta['eventId']])->save();
            if ($item->op === 'mover') {
                $resposta['criado'] = true;
            }
        }

        return $resposta;
    }

    /**
     * POST do legado: JSON em text/plain (o Apps Script não aceita preflight), com a chave junto.
     *
     * @param  array{url: string, token: string}  $config
     * @param  array<string, mixed>  $corpo
     * @return array<string, mixed>
     */
    private function chamar(array $config, array $corpo): array
    {
        try {
            $r = Http::connectTimeout(3)->timeout(5)->acceptJson()
                ->withBody((string) json_encode(['token' => $config['token']] + $corpo), 'text/plain;charset=utf-8')
                ->post($config['url']);
        } catch (ConnectionException) {
            throw new AcaoRecusada('sem resposta do Google');
        }
        $json = $r->json();
        if (! $r->successful() || ! is_array($json)) {
            throw new AcaoRecusada('HTTP '.$r->status());
        }
        if (($json['ok'] ?? false) !== true) {
            $motivo = is_string($json['motivo'] ?? null) ? $json['motivo'] : 'sem motivo';
            // Evento que já saiu da agenda: para excluir, isso é sucesso.
            if (($corpo['op'] ?? null) === 'excluir' && str_contains(mb_strtolower($motivo), 'nao encontrado')) {
                return $json;
            }
            throw new AcaoRecusada('Google recusou: '.$motivo);
        }

        /** @var array<string, mixed> $json */
        return $json;
    }

    private function ligada(): bool
    {
        $tenant = $this->context->current();

        return $tenant !== null && self::config($tenant) !== null;
    }

    /** @return list<string> */
    private function emailsAtivos(): array
    {
        return EmailAgenda::query()->where('ativo', true)->orderBy('id')->pluck('email')
            ->map(fn (mixed $e): string => mb_strtolower(trim((string) $e)))
            ->filter(fn (string $e): bool => str_contains($e, '@'))->values()->all();
    }

    /** @return array<string, mixed> */
    private function pendente(GoogleFila $item): array
    {
        return [self::PENDENTE => $item->id];
    }

    /** @return array{ok: false, motivo: string} */
    private static function desligada(): array
    {
        return ['ok' => false, 'motivo' => 'Google Agenda ainda não ligado no sistema'];
    }
}

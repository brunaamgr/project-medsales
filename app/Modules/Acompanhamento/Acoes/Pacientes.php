<?php

namespace App\Modules\Acompanhamento\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Acompanhamento\Models\Paciente;
use App\Modules\Operacao\Legado\AcaoRecusada;
use Carbon\CarbonImmutable;

/**
 * Cadastro de paciente do Acompanhamento (AC02a, ADR 0013): as gravações que o lib/dados/paciente.ts
 * do legado fazia no Supabase. As regras da tela (validarSoCadastro) valem aqui também, e o índice
 * único do banco por e-mail (23505 no legado) vira a mesma mensagem.
 */
final readonly class Pacientes
{
    public const MSG_EMAIL_DUPLICADO = 'Já existe uma paciente com este e-mail. Se ela foi arquivada, encontre-a em Pacientes, no filtro Arquivadas, e reative.';

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id: string}
     */
    public function pacientesInserir(array $dados): array
    {
        $nome = (string) preg_replace('/\s+/u', ' ', trim($this->texto($dados, 'nome')));
        $email = mb_strtolower(trim($this->texto($dados, 'email')));
        $whatsapp = trim($this->texto($dados, 'whatsapp'));
        $nascimento = trim($this->texto($dados, 'nascimento'));

        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 255) {
            throw new AcaoRecusada('Informe o nome completo (mínimo de 3 letras).');
        }
        if (preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u', $email) !== 1 || mb_strlen($email) > 254) {
            throw new AcaoRecusada('Informe um e-mail válido.');
        }
        $digitos = (string) preg_replace('/\D/', '', $whatsapp);
        if ($digitos !== '' && (strlen($digitos) < 10 || strlen($digitos) > 13)) {
            throw new AcaoRecusada('O WhatsApp deve ter de 10 a 13 números, com DDD.');
        }
        if ($nascimento !== '') {
            $partes = array_map('intval', explode('-', $nascimento));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $nascimento) !== 1 || ! checkdate($partes[1], $partes[2], $partes[0])) {
                throw new AcaoRecusada('Informe uma data de nascimento válida.');
            }
            if ($nascimento > CarbonImmutable::now(config()->string('app.display_timezone', 'America/Sao_Paulo'))->format('Y-m-d')) {
                throw new AcaoRecusada('A data de nascimento não pode ser no futuro.');
            }
        }

        if (Paciente::query()->where('email_hash', Paciente::hashDoEmail($email))->lockForUpdate()->exists()) {
            throw new AcaoRecusada(self::MSG_EMAIL_DUPLICADO);
        }

        $paciente = Paciente::query()->create([
            'nome' => $nome,
            'email' => $email,
            'whatsapp' => $whatsapp === '' ? null : $whatsapp,
            'nascimento' => $nascimento === '' ? null : $nascimento,
            'arquivada' => false,
            // Nasce com o acesso ao app bloqueado; a equipe libera na ficha conforme os atendimentos.
            'app_liberado' => false,
        ]);
        $this->audit->record('acompanhamento.paciente.cadastrada', $paciente);

        return ['id' => $paciente->id];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function pacientesArquivar(array $dados): array
    {
        return $this->arquivada($dados, true);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function pacientesReativar(array $dados): array
    {
        return $this->arquivada($dados, false);
    }

    /**
     * Exclui a paciente de vez (excluirPaciente do legado): a ficha e tudo o que é dela (atendimentos,
     * consultas, plano, marcações, respostas, exames, queixas, convites...) sai do banco em cascata.
     * Não dá para desfazer. A auditoria guarda só que houve a exclusão, sem dado da paciente.
     * Arquivos da paciente em disco ainda não existem no SaaS (fotos e exames chegam no AC06).
     *
     * @param  array<string, mixed>  $dados
     * @return array{arquivosFicaram: bool}
     */
    public function pacientesExcluir(array $dados): array
    {
        $paciente = Paciente::query()->whereKey($this->texto($dados, 'id'))->lockForUpdate()->first()
            ?? throw new AcaoRecusada('Não consegui excluir a paciente. Tente de novo.', 404);
        $this->audit->record('acompanhamento.paciente.excluida', $paciente);
        $paciente->delete();

        return ['arquivosFicaram' => false];
    }

    /**
     * Chave "Acesso ao app" da ficha: bloqueada, o app dela fica vazio (nada é apagado).
     *
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    public function pacientesAcessoApp(array $dados): array
    {
        $paciente = Paciente::query()->whereKey($this->texto($dados, 'id'))->first() ?? throw new AcaoRecusada('Paciente não encontrada.', 404);
        $liberado = $dados['liberado'] ?? null;
        if (! is_bool($liberado)) {
            throw new AcaoRecusada('Pedido inválido');
        }
        if ($paciente->app_liberado !== $liberado) {
            $paciente->update(['app_liberado' => $liberado]);
            $this->audit->record($liberado ? 'acompanhamento.paciente.app_liberado' : 'acompanhamento.paciente.app_bloqueado', $paciente);
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{ok: true}
     */
    private function arquivada(array $dados, bool $arquivada): array
    {
        $id = $this->texto($dados, 'id');
        $paciente = Paciente::query()->whereKey($id)->first() ?? throw new AcaoRecusada('Paciente não encontrada.', 404);
        if ($paciente->arquivada !== $arquivada) {
            $paciente->update(['arquivada' => $arquivada]);
            $this->audit->record($arquivada ? 'acompanhamento.paciente.arquivada' : 'acompanhamento.paciente.reativada', $paciente);
        }

        return ['ok' => true];
    }

    /** @param array<string, mixed> $dados */
    private function texto(array $dados, string $campo): string
    {
        $valor = $dados[$campo] ?? null;

        return is_string($valor) ? $valor : ($valor === null ? '' : throw new AcaoRecusada('Pedido inválido'));
    }
}

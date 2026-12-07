<?php

namespace App\Modules\Operacao\Pinhabel\Legado\Acoes;

use App\Core\Audit\AuditLogger;
use App\Modules\Operacao\Pinhabel\Legado\AcaoRecusada;
use App\Modules\Operacao\Pinhabel\Models\Consulta;
use App\Modules\Operacao\Pinhabel\Models\Paciente;

/**
 * Pacientes da Pinhabel (PB02): lista de nomes para o autocomplete e o cadastro, como o
 * lib/pacientes.mjs da ponte dela (nome padronizado, nome e telefone repetidos, código P0001).
 */
final readonly class Pacientes
{
    use Dados;

    /** Palavras que ficam em minúscula no meio do nome. */
    private const CONECTIVOS = ['de', 'da', 'do', 'dos', 'das', 'e', 'du'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function listarPacientes(array $dados): array
    {
        $pacientes = Paciente::query()->orderBy('nome_completo')->pluck('nome_completo')
            ->map(fn (mixed $n): string => trim(is_scalar($n) ? (string) $n : ''))->filter()->values()->all();

        return ['ok' => true, 'pacientes' => $pacientes];
    }

    /**
     * 1. nome com 3+ letras; 2. telefone com DDD; 3. nome repetido bloqueia; 4. telefone repetido
     * só avisa (a tela pergunta e reenvia com confirmar_telefone); 5. próximo P#### e grava.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function cadastrarPaciente(array $dados): array
    {
        $nome = self::tituloNome($this->texto($dados, 'nome') ?? '');
        if (mb_strlen($nome) < 3) {
            throw new AcaoRecusada('nome inválido');
        }
        $telefone = $this->texto($dados, 'telefone', 40) ?? '';
        $digitos = (string) preg_replace('/\D/', '', $telefone);
        if (strlen($digitos) < 10) {
            throw new AcaoRecusada('telefone obrigatório (com DDD)');
        }

        $alvo = self::norm($nome);
        $mesmoNome = Paciente::query()->where('nome_busca', Paciente::normalizarNome($nome))->get()
            ->contains(fn (Paciente $p): bool => self::norm($p->nome_completo) === $alvo);
        if ($mesmoNome) {
            throw new AcaoRecusada('paciente já existe');
        }

        if (($dados['confirmar_telefone'] ?? false) !== true) {
            $outro = Paciente::query()->where('telefone_hash', Paciente::hashTelefone($digitos))->first();
            if ($outro !== null) {
                return ['ok' => false, 'duplicata_telefone' => true, 'paciente_existente' => trim($outro->nome_completo), 'telefone' => $telefone];
            }
        }

        $paciente = Paciente::query()->create([
            'codigo' => $this->proximoCodigo(),
            'nome_completo' => $nome,
            'telefone' => $telefone,
        ]);
        $this->audit->record('operacao_pinhabel.paciente.cadastrado', $paciente, after: ['codigo' => $paciente->codigo]);

        return ['ok' => true, 'paciente' => $nome, 'id_paciente' => $paciente->codigo, 'operador' => $this->operador()];
    }

    /**
     * Telefone do cadastro, para a Agenda Cirúrgica preencher (PB04). Nome igual, sem diferenciar maiúscula.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function buscarTelefonePaciente(array $dados): array
    {
        $nome = $this->texto($dados, 'paciente') ?? '';
        $alvo = self::norm($nome);
        $paciente = $alvo === '' ? null : Paciente::query()->where('nome_busca', Paciente::normalizarNome($nome))->orderBy('id')->get()
            ->first(fn (Paciente $p): bool => self::norm($p->nome_completo) === $alvo);

        return ['ok' => true, 'telefone' => trim((string) $paciente?->telefone)];
    }

    /**
     * Consultora da consulta mais recente da paciente (ignora consultora vazia), para o Fechamento (PB04).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function buscarConsultoraDoPaciente(array $dados): array
    {
        $nome = $this->texto($dados, 'paciente');
        if ($nome === null) {
            return ['ok' => true, 'consultora' => ''];
        }
        $alvo = self::norm($nome);
        $consulta = Consulta::query()->where('paciente', 'like', addcslashes($nome, '%_\\'))->whereNotNull('consultora')->where('consultora', '!=', '')
            ->orderByDesc('data_consulta')->orderByDesc('id')->get()
            ->first(fn (Consulta $c): bool => self::norm($c->paciente) === $alvo);

        return ['ok' => true, 'consultora' => trim((string) $consulta?->consultora)];
    }

    /** P + (maior número já usado + 1), com 4 dígitos; buracos na sequência ficam. */
    private function proximoCodigo(): string
    {
        $maior = 0;
        foreach (Paciente::query()->where('codigo', 'like', 'P%')->lockForUpdate()->pluck('codigo') as $codigo) {
            if (is_string($codigo) && preg_match('/^P(\d+)$/i', trim($codigo), $m) === 1) {
                $maior = max($maior, (int) $m[1]);
            }
        }

        return 'P'.str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * "CARLOS JOSÉ" → "Carlos José"; conectivos em minúscula; maiúscula também depois de hífen
     * e apóstrofo (Ana-Maria, D'Angelo); vírgula e pontuação solta nas pontas saem.
     */
    public static function tituloNome(string $nome): string
    {
        $limpo = (string) preg_replace('/[,;]+/u', ' ', $nome);
        $limpo = (string) preg_replace('/\s+/u', ' ', $limpo);
        $limpo = trim((string) preg_replace('/^[\s.,;:\-]+|[\s.,;:\-]+$/u', '', $limpo));
        if ($limpo === '') {
            return '';
        }

        $palavras = explode(' ', mb_strtolower($limpo));
        foreach ($palavras as $i => $p) {
            if ($i > 0 && in_array($p, self::CONECTIVOS, true)) {
                continue;
            }
            $palavras[$i] = (string) preg_replace_callback('/(^|[-\'])(\p{L})/u', fn (array $m): string => $m[1].mb_strtoupper($m[2]), $p);
        }

        return implode(' ', $palavras);
    }
}

<?php

namespace App\Modules\PreAnamnese;

use App\Modules\Operacao\Legado\AcaoRecusada;
use App\Modules\PreAnamnese\Models\Arquivo;
use App\Shared\Support\Cpf;
use Carbon\CarbonImmutable;

/**
 * Confere no servidor o que o formulário público confere na tela (ADR 0014), com as mesmas mensagens,
 * contra as perguntas atuais. Correções sobre o legado, aceitas pela PO:
 * - a escolha obrigatória passa a ser exigida;
 * - o detalhe de uma opção desmarcada não é gravado;
 * - chave que não está nas perguntas não entra;
 * - anexo só entra se subiu neste envio, e os dados dele vêm do banco.
 */
final class Conferencia
{
    public const MSG_NOME = 'Digite seu nome completo, nome e sobrenome.';

    public const MSG_CPF_INCOMPLETO = 'CPF incompleto, faltam números.';

    public const MSG_CPF = 'Confira o CPF: parece ter algum número trocado.';

    public const MSG_FALTANDO = 'Preenche esse campo, por favor.';

    public const MSG_INVALIDO = 'Confira as respostas e tente de novo.';

    public const MSG_ENVIO = 'Esta página ficou aberta por muito tempo. Atualize a página e envie de novo.';

    private const TEXTO_MAX = 5000;

    /**
     * @param  array<string, mixed>  $entrada  {nome, cpf, respostas}
     * @return array{nome: string, cpf: string, respostas: array<string, mixed>, arquivos: list<Arquivo>}
     */
    public function conferir(Perguntas $perguntas, array $entrada, string $envio): array
    {
        $nome = trim((string) preg_replace('/\s+/u', ' ', is_string($entrada['nome'] ?? null) ? $entrada['nome'] : ''));
        $partes = array_filter(explode(' ', $nome), fn (string $p): bool => mb_strlen($p) >= 2);
        if (count($partes) < 2 || mb_strlen($nome) > 200) {
            throw new AcaoRecusada(self::MSG_NOME);
        }
        $cpf = Cpf::digits(is_string($entrada['cpf'] ?? null) ? $entrada['cpf'] : '');
        if (strlen($cpf) < 11) {
            throw new AcaoRecusada(self::MSG_CPF_INCOMPLETO);
        }
        if (! Cpf::isValid($cpf)) {
            throw new AcaoRecusada(self::MSG_CPF);
        }

        $bruto = is_array($entrada['respostas'] ?? null) ? $entrada['respostas'] : [];
        $respostas = [];
        $usados = [];

        foreach ($perguntas->etapas() as $etapa) {
            $tipoEtapa = $etapa['tipo'] ?? null;
            if ($tipoEtapa !== 'pergunta' && $tipoEtapa !== 'dados_pessoais') {
                continue;
            }
            $abertos = [];
            foreach (Perguntas::campos($etapa) as $campo) {
                $id = (string) ($campo['id'] ?? '');
                if ($id === '' || $id === 'nome' || $id === 'cpf') {
                    continue;
                }
                $valor = $this->valor($campo, $bruto[$id] ?? null, $envio, $usados);
                if ($valor === null) {
                    if ($tipoEtapa === 'pergunta' && ($campo['required'] ?? false) === true && ($campo['tipo'] ?? '') !== 'arquivos') {
                        $faltando = $campo['erro_faltando'] ?? null;
                        throw new AcaoRecusada(is_string($faltando) && $faltando !== '' ? $faltando : self::MSG_FALTANDO);
                    }

                    continue;
                }
                $respostas[$id] = $valor;
                $escolhidos = is_array($valor) ? $valor : [$valor];
                foreach ((array) ($campo['opcoes'] ?? []) as $op) {
                    if (is_array($op) && isset($op['condicional']) && in_array($op['valor'] ?? null, $escolhidos, true)) {
                        $abertos[(string) $op['condicional']] = true;
                    }
                }
            }
            // Detalhe da opção ("Qual doença?"): só o text e o checkbox, como o coletar() do legado, e só se a opção está marcada.
            foreach (Perguntas::condicionais($etapa) as $chave => $cond) {
                $id = (string) ($cond['id'] ?? '');
                if ($id === '' || ! isset($abertos[$chave]) || ! in_array($cond['tipo'] ?? null, ['text', 'checkbox'], true)) {
                    continue;
                }
                $valor = $this->valor($cond, $bruto[$id] ?? null, $envio, $usados);
                if ($valor !== null) {
                    $respostas[$id] = $valor;
                }
            }
        }

        return ['nome' => $nome, 'cpf' => substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9), 'respostas' => $respostas, 'arquivos' => array_values($usados)];
    }

    /**
     * Valor gravado de um campo (null: não respondeu). Formato errado é recusado.
     *
     * @param  array<string, mixed>  $campo
     * @param  array<string, Arquivo>  $usados
     * @return string|list<mixed>|null
     */
    private function valor(array $campo, mixed $v, string $envio, array &$usados): string|array|null
    {
        $tipo = $campo['tipo'] ?? '';
        if ($v === null || $v === '' || $v === []) {
            return null;
        }

        if ($tipo === 'checkbox') {
            if (! is_array($v) || ! array_is_list($v)) {
                throw new AcaoRecusada(self::MSG_INVALIDO);
            }
            $validos = Perguntas::valores($campo);
            $marcados = array_values(array_unique(array_map(fn ($x): string => is_string($x) ? $x : '', $v)));
            foreach ($marcados as $m) {
                if (! in_array($m, $validos, true)) {
                    throw new AcaoRecusada(self::MSG_INVALIDO);
                }
            }

            return $marcados;
        }

        if ($tipo === 'arquivos') {
            if (! is_array($v)) {
                throw new AcaoRecusada(self::MSG_INVALIDO);
            }
            $ids = array_values(array_unique(array_filter(array_map(fn ($a): ?string => is_array($a) && is_string($a['path'] ?? null) ? $a['path'] : null, $v))));
            $categorias = array_map(fn ($c): string => (string) ($c['id'] ?? ''), array_filter((array) ($campo['categorias'] ?? []), 'is_array'));
            $itens = [];
            foreach (Arquivo::query()->where('envio', $envio)->whereNull('resposta_id')->whereIn('id', $ids)->orderBy('criado_em')->orderBy('id')->get() as $arquivo) {
                if (in_array($arquivo->categoria, $categorias, true)) {
                    $usados[$arquivo->id] = $arquivo;
                    $itens[] = $arquivo->item();
                }
            }

            return $itens === [] ? null : $itens;
        }

        if (! is_string($v)) {
            throw new AcaoRecusada(self::MSG_INVALIDO);
        }
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        if (mb_strlen($v) > self::TEXTO_MAX) {
            throw new AcaoRecusada(self::MSG_INVALIDO);
        }
        if (($tipo === 'radio' || $tipo === 'select') && ! in_array($v, Perguntas::valores($campo), true)) {
            throw new AcaoRecusada(self::MSG_INVALIDO);
        }
        if ($tipo === 'data') {
            // Como o max= do campo: data de verdade e não no futuro.
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $d) !== 1 || ! checkdate((int) $d[2], (int) $d[3], (int) $d[1])
                || $v > CarbonImmutable::now('America/Sao_Paulo')->format('Y-m-d')) {
                throw new AcaoRecusada(self::MSG_INVALIDO);
            }
        }

        return $v;
    }
}

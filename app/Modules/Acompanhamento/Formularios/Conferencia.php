<?php

namespace App\Modules\Acompanhamento\Formularios;

/**
 * Conferência antes de publicar um modelo (AC03b, ADR 0013): a mesma do lib/formularios/editor.ts
 * do legado (problemasForm, problemasAnamnese e problemasFormularioAbas), com as mesmas mensagens.
 * A tela confere antes de chamar; o servidor confere de novo para nenhum pedido publicar um modelo
 * quebrado. Devolve a lista de problemas (vazia = pode publicar).
 */
final class Conferencia
{
    public const LIMITE_BOAS_VINDAS = 2000;

    public const BLOCOS = ['exames' => 'Exames', 'medidas' => 'Peso e medidas', 'fotos' => 'Fotos para acompanhamento'];

    private const TEM_OPCOES = ['sim_nao', 'escolha', 'multipla'];

    /**
     * Anamnese da doutora e tipo de consulta ({secoes}).
     *
     * @param  array<mixed>  $form
     * @return list<string>
     */
    public static function anamnese(array $form): array
    {
        $problemas = self::form('Anamnese', self::lista($form['secoes'] ?? null), true);
        if (! self::temPerguntaVisivel(self::lista($form['secoes'] ?? null))) {
            $problemas[] = 'Anamnese: crie pelo menos uma pergunta.';
        }

        return array_values(array_unique($problemas));
    }

    /**
     * Formulário da paciente ({abas, boas_vindas?}).
     *
     * @param  array<mixed>  $form
     * @return list<string>
     */
    public static function formularioAbas(array $form): array
    {
        $problemas = [];
        $abas = self::lista($form['abas'] ?? null);
        if ($abas === []) {
            $problemas[] = 'Crie pelo menos uma aba.';
        }
        $ids = [];
        $blocos = [];
        foreach ($abas as $i => $aba) {
            $aba = is_array($aba) ? $aba : [];
            $titulo = self::aparado($aba['titulo'] ?? '');
            $id = self::texto($aba['id'] ?? '');
            $nome = $titulo !== '' ? 'Aba "'.$titulo.'"' : 'Aba '.($i + 1);
            $rotulo = $titulo !== '' ? $titulo : (string) ($i + 1);
            if ($titulo === '') {
                $problemas[] = 'Dê um nome a todas as abas.';
            }
            if (isset($ids[$id])) {
                $problemas[] = 'Há duas abas com o mesmo código ('.$id.').';
            }
            $ids[$id] = true;
            if (array_key_exists('bloco', $aba) && $aba['bloco'] !== null) {
                $bloco = self::texto($aba['bloco']);
                if (! isset(self::BLOCOS[$bloco])) {
                    $problemas[] = 'A aba "'.$rotulo.'" usa um bloco que não existe.';
                } elseif (isset($blocos[$bloco])) {
                    $problemas[] = 'O bloco "'.self::BLOCOS[$bloco].'" aparece em mais de uma aba.';
                }
                $blocos[$bloco] = true;

                continue;
            }
            $secoes = self::lista($aba['secoes'] ?? null);
            array_push($problemas, ...self::form($nome, $secoes, false, $nome.': "só da equipe" não vale no formulário da paciente.'));
            if (! self::temPerguntaVisivel($secoes)) {
                $problemas[] = 'A aba "'.$rotulo.'" não tem nenhuma pergunta visível.';
            }
        }
        if (mb_strlen(self::texto($form['boas_vindas'] ?? '')) > self::LIMITE_BOAS_VINDAS) {
            $problemas[] = 'Boas-vindas: use no máximo '.self::LIMITE_BOAS_VINDAS.' caracteres.';
        }

        return array_values(array_unique($problemas));
    }

    /**
     * Problemas das seções e perguntas, com `nome` na frente de cada mensagem (problemasForm).
     *
     * @param  list<mixed>  $secoes
     * @return list<string>
     */
    private static function form(string $nome, array $secoes, bool $soEquipe, ?string $msgSoEquipe = null): array
    {
        $msgSoEquipe ??= $nome.': "só da equipe" vale apenas na anamnese da doutora.';
        $problemas = [];
        /** @var array<string, array<mixed>> $porId */
        $porId = [];
        foreach ($secoes as $s) {
            $s = is_array($s) ? $s : [];
            if (self::aparado($s['titulo'] ?? '') === '') {
                $problemas[] = $nome.': dê um título a todas as seções.';
            }
            foreach (self::lista($s['perguntas'] ?? null) as $p) {
                $p = is_array($p) ? $p : [];
                $id = self::texto($p['id'] ?? '');
                if (isset($porId[$id])) {
                    $problemas[] = $nome.': há duas perguntas com o mesmo código ('.$id.').';
                }
                $porId[$id] = $p;
            }
        }

        foreach ($porId as $id => $p) {
            $rotulo = self::aparado($p['rotulo'] ?? '');
            $nomeP = $rotulo !== '' ? '"'.$rotulo.'"' : 'sem texto';
            if ($rotulo === '') {
                $problemas[] = $nome.': há uma pergunta sem texto.';
            }
            if (($p['so_equipe'] ?? false) === true && ! $soEquipe) {
                $problemas[] = $msgSoEquipe;
            }
            if (($p['escondida'] ?? false) === true) {
                continue;
            }
            $tipo = self::texto($p['tipo'] ?? '');
            if (in_array($tipo, self::TEM_OPCOES, true)) {
                $ops = self::opcoesDe($p);
                $visiveis = array_filter($ops, fn (array $o): bool => ($o['escondida'] ?? false) !== true);
                $minimo = $tipo === 'escolha' ? 2 : 1;
                if (count($visiveis) < $minimo) {
                    $problemas[] = $nome.': a pergunta '.$nomeP.' precisa de pelo menos '.($minimo === 2 ? 'duas opções visíveis' : 'uma opção visível').'.';
                }
                foreach ($ops as $o) {
                    if (self::aparado($o['rotulo'] ?? '') === '') {
                        $problemas[] = $nome.': a pergunta '.$nomeP.' tem uma opção sem texto.';
                        break;
                    }
                }
                foreach ($ops as $o) {
                    $complemento = self::texto($o['complemento'] ?? '');
                    if ($complemento === '') {
                        continue;
                    }
                    if (! isset($porId[$complemento]) || $complemento === (string) $id) {
                        $problemas[] = $nome.': o seguimento da opção "'.self::texto($o['rotulo'] ?? '').'" em '.$nomeP.' aponta para uma pergunta que não existe.';
                    }
                }
            }
            $geral = self::texto($p['complementoGeral'] ?? '');
            if ($geral !== '' && (! isset($porId[$geral]) || $geral === (string) $id)) {
                $problemas[] = $nome.': o seguimento geral de '.$nomeP.' aponta para uma pergunta que não existe.';
            }
            $min = $p['min'] ?? null;
            $max = $p['max'] ?? null;
            if ($tipo === 'numero' && (is_int($min) || is_float($min)) && (is_int($max) || is_float($max)) && $min > $max) {
                $problemas[] = $nome.': em '.$nomeP.', o mínimo é maior que o máximo.';
            }
        }

        return $problemas;
    }

    /**
     * Opções da pergunta; sim/não sem opções ganha Sim e Não (opcoesDe do legado).
     *
     * @param  array<mixed>  $p
     * @return list<array<mixed>>
     */
    private static function opcoesDe(array $p): array
    {
        $ops = array_values(array_filter(self::lista($p['opcoes'] ?? null), 'is_array'));
        if (($p['tipo'] ?? null) !== 'sim_nao') {
            return $ops;
        }

        return array_map(function (array $padrao) use ($ops): array {
            foreach ($ops as $o) {
                if (($o['id'] ?? null) === $padrao['id']) {
                    return array_merge($padrao, $o);
                }
            }

            return $padrao;
        }, [['id' => 'sim', 'rotulo' => 'Sim'], ['id' => 'nao', 'rotulo' => 'Não']]);
    }

    /** @param list<mixed> $secoes */
    private static function temPerguntaVisivel(array $secoes): bool
    {
        foreach ($secoes as $s) {
            foreach (self::lista(is_array($s) ? ($s['perguntas'] ?? null) : null) as $p) {
                if (is_array($p) && ($p['escondida'] ?? false) !== true) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<mixed> */
    private static function lista(mixed $valor): array
    {
        return is_array($valor) && array_is_list($valor) ? $valor : [];
    }

    private static function texto(mixed $valor): string
    {
        return is_string($valor) ? $valor : (is_int($valor) || is_float($valor) ? (string) $valor : '');
    }

    /** O trim() do JavaScript (espaços Unicode incluídos). */
    private static function aparado(mixed $valor): string
    {
        return (string) preg_replace('/^\s+|\s+$/u', '', self::texto($valor));
    }
}

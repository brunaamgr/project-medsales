<?php

namespace App\Shared\Legado;

/** Lê campos de um pedido de tela copiada sem confiar no tipo que veio do navegador. */
final readonly class Campos
{
    /** @param array<array-key, mixed> $dados */
    public function __construct(private array $dados) {}

    public static function de(mixed $dados): self
    {
        return new self(is_array($dados) ? $dados : []);
    }

    public function tem(string $campo): bool
    {
        return array_key_exists($campo, $this->dados);
    }

    public function texto(string $campo, int $max, string $padrao = ''): string
    {
        $valor = $this->dados[$campo] ?? null;

        return is_scalar($valor) && ! is_bool($valor) ? mb_substr(trim((string) $valor), 0, $max) : $padrao;
    }

    /**
     * Lista de textos, sem vazios.
     *
     * @return list<string>
     */
    public function textos(string $campo, int $max, int $itens = 200): array
    {
        $textos = [];
        foreach (array_slice($this->lista($campo), 0, $itens) as $valor) {
            $texto = is_scalar($valor) ? mb_substr(trim((string) $valor), 0, $max) : '';
            if ($texto !== '') {
                $textos[] = $texto;
            }
        }

        return $textos;
    }

    /** @return list<mixed> */
    public function lista(string $campo): array
    {
        $valor = $this->dados[$campo] ?? null;

        return is_array($valor) ? array_values($valor) : [];
    }

    /** Identificador que a tela cria ("pop_1700…_ab12c"): letras, números, hífen e sublinhado. */
    public function codigo(string $campo): string
    {
        $codigo = $this->texto($campo, 64);

        return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $codigo) === 1 ? $codigo : '';
    }
}

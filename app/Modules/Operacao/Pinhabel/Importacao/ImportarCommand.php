<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use App\Core\Audit\AuditLogger;
use App\Core\Employees\FirstAccess;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Shared\Support\Transaction;
use Illuminate\Console\Command;
use Throwable;

/**
 * PB12 (ADR 0015): importa a Operação da Pinhabel do export do Supabase. Sem --gravar, faz tudo
 * dentro de uma transação e desfaz no fim (simulação: mostra o que entraria e os problemas).
 */
final class ImportarCommand extends Command
{
    protected $signature = 'pinhabel:importar
        {cliente : subdomínio do cliente no SaaS}
        {arquivos* : CSVs do export do Supabase (colunas tabela e dados)}
        {--gravar : grava de verdade (sem isso, só simula)}
        {--substituir : apaga a Operação da Pinhabel desse cliente antes de importar}
        {--com-google : mantém eventos e e-mails do Google Agenda (só na migração definitiva)}
        {--equipe : importa só as operadoras (PB13): funcionárias sem senha, com link de primeiro acesso}';

    protected $description = 'Importa a Operação da Pinhabel a partir do export do Supabase';

    public function handle(TenantContext $context, AuditLogger $audit): int
    {
        $tenant = Tenant::query()->where('subdomain', (string) $this->argument('cliente'))->first();
        if ($tenant === null) {
            $this->error('Cliente não encontrado.');

            return self::FAILURE;
        }

        try {
            /** @var list<string> $arquivos */
            $arquivos = array_values((array) $this->argument('arquivos'));
            $tabelas = Importador::ler($arquivos);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $gravar = (bool) $this->option('gravar');
        if ((bool) $this->option('equipe')) {
            return $this->equipe($context, $tenant, $tabelas['operadores'] ?? null, $gravar);
        }

        $substituir = (bool) $this->option('substituir');
        $comGoogle = (bool) $this->option('com-google');
        $this->info(($gravar ? 'IMPORTAÇÃO' : 'SIMULAÇÃO (nada é gravado)')." no cliente {$tenant->name} ({$tenant->subdomain}).");

        return $context->run($tenant, function () use ($tabelas, $gravar, $substituir, $comGoogle, $audit): int {
            $existentes = Importador::existentes();
            if ($existentes > 0 && ! $substituir) {
                $this->error("Esse cliente já tem {$existentes} registro(s) da Operação da Pinhabel. Use --substituir para apagar e importar de novo.");

                return self::FAILURE;
            }

            try {
                $resultado = Transaction::run(function () use ($tabelas, $gravar, $substituir, $comGoogle, $audit): array {
                    if ($substituir) {
                        Importador::apagar();
                    }
                    $resultado = (new Importador)->importar($tabelas, $comGoogle);
                    if (! $gravar) {
                        // Simulação: a exceção desfaz a transação e leva o relatório.
                        throw new SimulacaoDesfeita($resultado);
                    }
                    $audit->record('operacao_pinhabel.importacao.concluida', after: [
                        'substituiu' => $substituir, 'com_google' => $comGoogle, 'gravados' => $resultado['gravados'],
                    ]);

                    return $resultado;
                });
            } catch (SimulacaoDesfeita $s) {
                /** @var array{gravados: array<string, int>, avisos: list<string>} $resultado */
                $resultado = $s->resultado;
            } catch (Throwable $e) {
                $this->error('Nada foi gravado. '.$e->getMessage());

                return self::FAILURE;
            }

            $this->relatorio($tabelas, $resultado);
            $gravar
                ? $this->info('Importação concluída.')
                : $this->warn('Simulação concluída: nada foi gravado. Rode de novo com --gravar para importar.');

            return self::SUCCESS;
        });
    }

    /**
     * PB13: só a Equipe, em transação; na simulação nada fica gravado e nenhum link é gerado.
     *
     * @param  list<array<string, mixed>>|null  $operadores
     */
    private function equipe(TenantContext $context, Tenant $tenant, ?array $operadores, bool $gravar): int
    {
        if ($operadores === null) {
            $this->error('A tabela operadores não veio no arquivo.');

            return self::FAILURE;
        }
        $this->info(($gravar ? 'EQUIPE' : 'SIMULAÇÃO DA EQUIPE (nada é gravado)')." no cliente {$tenant->name} ({$tenant->subdomain}).");

        return $context->run($tenant, function () use ($operadores, $gravar): int {
            try {
                $pessoas = Transaction::run(function () use ($operadores, $gravar): array {
                    $pessoas = app(Equipe::class)->importar($operadores, $gravar);
                    if (! $gravar) {
                        throw new SimulacaoDesfeita(['equipe' => $pessoas]);
                    }

                    return $pessoas;
                });
            } catch (SimulacaoDesfeita $s) {
                /** @var list<array{nome: string, login: string, perfil: string, consultora: bool, situacao: string, link: string|null}> $pessoas */
                $pessoas = $s->resultado['equipe'];
            } catch (Throwable $e) {
                $this->error('Nada foi gravado. '.$e->getMessage());

                return self::FAILURE;
            }

            $this->table(['Nome', 'Login', 'Perfil', 'Consultora', 'Situação'], array_map(
                fn (array $p): array => [$p['nome'], $p['login'], $p['perfil'], $p['consultora'] ? 'sim' : 'não', $p['situacao']], $pessoas));
            $this->line('A senha e as permissões por pessoa do legado não vêm: cada uma cria a senha pelo link e acessa o que o perfil libera em Perfis.');

            if (! $gravar) {
                $this->warn('Simulação concluída: nada foi gravado. Rode de novo com --gravar para criar as contas e os links.');

                return self::SUCCESS;
            }

            $this->info('Links de primeiro acesso (valem uma vez, por '.FirstAccess::DAYS.' dias). Envie cada um só para a pessoa:');
            foreach ($pessoas as $p) {
                if ($p['link'] !== null) {
                    $this->line("{$p['nome']} ({$p['login']}): {$p['link']}");
                }
            }
            $this->info('Equipe concluída. Se um link vencer ou se perder, gere outro em Equipe.');

            return self::SUCCESS;
        });
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $tabelas
     * @param  array{gravados: array<string, int>, avisos: list<string>}  $resultado
     */
    private function relatorio(array $tabelas, array $resultado): void
    {
        $linhas = [];
        foreach (Importador::TABELAS as $origem => $destino) {
            $lidas = count($tabelas[$origem] ?? []);
            $gravadas = $resultado['gravados'][$origem] ?? 0;
            $linhas[] = [$origem, $destino, $lidas, $gravadas, isset($tabelas[$origem]) ? ($lidas === $gravadas ? 'ok' : 'CONFERIR') : 'não veio no arquivo'];
        }
        $this->table(['Supabase', 'SaaS', 'Lidas', 'Gravadas', ''], $linhas);

        foreach (Importador::FORA as $tabela => $motivo) {
            if (isset($tabelas[$tabela])) {
                $this->line("Fora da importação: {$tabela} (".count($tabelas[$tabela])." linhas): {$motivo}.");
            }
        }
        foreach ($resultado['avisos'] as $aviso) {
            $this->warn($aviso);
        }
    }
}

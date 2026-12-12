<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use App\Core\Audit\AuditLogger;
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
        {--com-google : mantém eventos e e-mails do Google Agenda (só na migração definitiva)}';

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

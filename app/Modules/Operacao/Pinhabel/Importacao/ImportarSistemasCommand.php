<?php

namespace App\Modules\Operacao\Pinhabel\Importacao;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Entitlements;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Shared\Support\Transaction;
use Illuminate\Console\Command;
use Throwable;

/**
 * ADR 0021: importa Processos, Scripts, Bonificações e Precificação do export do Supabase. Sem --gravar, faz tudo
 * dentro de uma transação e desfaz no fim (simulação).
 */
final class ImportarSistemasCommand extends Command
{
    protected $signature = 'pinhabel:importar-sistemas
        {cliente : subdomínio do cliente no SaaS}
        {arquivos* : CSVs do export do Supabase (colunas tabela e dados)}
        {--so=* : só este sistema (processos, scripts, bonificacoes ou precificacao); pode repetir}
        {--gravar : grava de verdade (sem isso, só simula)}
        {--substituir : apaga o que o cliente já tem nesses sistemas antes de importar}';

    protected $description = 'Importa POPs, scripts, bonificações e preços da Pinhabel a partir do export do Supabase';

    public function handle(TenantContext $context, AuditLogger $audit, Entitlements $entitlements): int
    {
        $tenant = Tenant::query()->where('subdomain', (string) $this->argument('cliente'))->first();
        if ($tenant === null) {
            $this->error('Cliente não encontrado.');

            return self::FAILURE;
        }

        $modulos = ImportadorSistemas::modulos();
        $so = array_map(strval(...), (array) $this->option('so'));
        if (($errados = array_diff($so, array_keys($modulos))) !== []) {
            $this->error('Sistema desconhecido: '.implode(', ', $errados).'. Use '.implode(', ', array_keys($modulos)).'.');

            return self::FAILURE;
        }

        try {
            /** @var list<string> $arquivos */
            $arquivos = array_values((array) $this->argument('arquivos'));
            $tabelas = ImportadorSistemas::ler($arquivos);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // Só entra o sistema que veio no arquivo, e inteiro: com --substituir, uma tabela esquecida seria apagada.
        $escolhidos = [];
        foreach ($modulos as $modulo => $nomes) {
            $faltam = array_values(array_diff($nomes, array_keys($tabelas)));
            if (($so !== [] && ! in_array($modulo, $so, true)) || ($so === [] && count($faltam) === count($nomes))) {
                continue;
            }
            if ($faltam !== []) {
                $this->error("O arquivo não traz todas as tabelas de {$modulo}. Faltam: ".implode(', ', $faltam).'.');

                return self::FAILURE;
            }
            $escolhidos[] = $modulo;
        }
        if ($escolhidos === []) {
            $this->error('O arquivo não tem nenhuma tabela desses sistemas.');

            return self::FAILURE;
        }

        $gravar = (bool) $this->option('gravar');
        $substituir = (bool) $this->option('substituir');
        $this->info(($gravar ? 'IMPORTAÇÃO' : 'SIMULAÇÃO (nada é gravado)')." no cliente {$tenant->name} ({$tenant->subdomain}): ".implode(', ', $escolhidos).'.');

        return $context->run($tenant, function () use ($escolhidos, $modulos, $tabelas, $gravar, $substituir, $audit, $entitlements): int {
            foreach ($escolhidos as $modulo) {
                $existentes = ImportadorSistemas::existentes($modulo);
                if ($existentes > 0 && ! $substituir) {
                    $this->error("Esse cliente já tem {$existentes} registro(s) em {$modulo}. Use --substituir para apagar e importar de novo, ou --so para escolher outro sistema.");

                    return self::FAILURE;
                }
                if ($existentes > 0) {
                    $this->warn("{$modulo}: ".($gravar ? 'apagando' : 'seriam apagados')." {$existentes} registro(s) que o cliente já tem.");
                }
                if (! $entitlements->feature("{$modulo}.painel")) {
                    $this->warn("{$modulo}: o módulo ainda não está liberado para esse cliente. Os dados entram, mas só aparecem depois de liberar na plataforma.");
                }
            }

            try {
                $resultados = Transaction::run(function () use ($escolhidos, $tabelas, $gravar, $substituir, $audit): array {
                    $resultados = [];
                    foreach ($escolhidos as $modulo) {
                        $resultados[$modulo] = (new ImportadorSistemas)->importar($modulo, $tabelas);
                    }
                    if (! $gravar) {
                        throw new SimulacaoDesfeita($resultados);
                    }
                    $audit->record('operacao_pinhabel.importacao_sistemas.concluida', after: [
                        'substituiu' => $substituir, 'gravados' => array_map(fn (array $r): int => array_sum($r['gravados']), $resultados),
                    ]);

                    return $resultados;
                });
            } catch (SimulacaoDesfeita $s) {
                /** @var array<string, array{gravados: array<string, int>, avisos: list<string>}> $resultados */
                $resultados = $s->resultado;
            } catch (Throwable $e) {
                $this->error('Nada foi gravado. '.$e->getMessage());

                return self::FAILURE;
            }

            $linhas = [];
            foreach ($resultados as $modulo => $resultado) {
                foreach ($modulos[$modulo] as $tabela) {
                    $lidas = count($tabelas[$tabela]);
                    $gravadas = $resultado['gravados'][$tabela] ?? 0;
                    $linhas[] = [$modulo, $tabela, $lidas, $gravadas, $lidas === $gravadas ? 'ok' : 'CONFERIR'];
                }
            }
            $this->table(['Sistema', 'Tabela', 'Lidas', 'Gravadas', ''], $linhas);
            foreach ($resultados as $resultado) {
                foreach (array_count_values($resultado['avisos']) as $aviso => $vezes) {
                    $this->warn($vezes > 1 ? "{$aviso} ({$vezes}x)" : $aviso);
                }
            }
            $gravar
                ? $this->info('Importação concluída.')
                : $this->warn('Simulação concluída: nada foi gravado. Rode de novo com --gravar para importar.');

            return self::SUCCESS;
        });
    }
}

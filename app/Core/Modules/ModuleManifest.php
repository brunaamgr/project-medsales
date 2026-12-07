<?php

namespace App\Core\Modules;

use App\Core\Modules\Exceptions\InvalidModuleManifest;

/**
 * Representa o module.php já validado. Um manifesto inválido derruba o boot:
 * é melhor falhar cedo do que subir com permissão faltando.
 */
final readonly class ModuleManifest
{
    /**
     * @param  list<string>  $dependencies
     * @param  array<string, array{name: string, default: bool, available: bool, essential: bool, requires: string|null, needs: list<string>, inherits: string|null, group: string|null}>  $features
     * @param  array<string, string>  $platformMenu  rota => rótulo no painel da plataforma
     * @param  array<string, array{description: string, feature: string|null, super_only: bool}>  $permissions
     * @param  array<string, string>  $renamed  slug antigo => slug novo (funcionalidade ou permissão que mudou de nome ou de módulo)
     * @param  array<string, array{path: string, url: string, name: string}>  $parts  nome => pasta e URL de cada parte (ADR 0018)
     * @param  array<string, array{name: string, description: string}>  $groups  grupos das funcionalidades na plataforma (ADR 0018)
     */
    private function __construct(
        public string $slug,
        public string $name,
        public string $version,
        public array $dependencies,
        public bool $defaultEnabled,
        public array $features,
        public array $permissions,
        public string $path,
        public array $platformMenu = [],
        public array $renamed = [],
        // Caminho da URL do módulo no endereço do cliente (ADR 0015); sem "url" no manifesto, é o slug.
        public string $url = '',
        // Partes do módulo em pasta própria (ADR 0018): rotas, views e migrations com o nome da parte.
        public array $parts = [],
        public array $groups = [],
    ) {}

    /**
     * Nome (prefixo de rota e de view) => pasta e URL: o módulo e cada parte dele.
     *
     * @return array<string, array{path: string, url: string, name: string}>
     */
    public function sections(): array
    {
        return [$this->slug => ['path' => $this->path, 'url' => $this->urlPrefix(), 'name' => $this->name], ...$this->parts];
    }

    /** Prefixo das rotas do módulo (ex.: "operacao/pinhabel"). */
    public function urlPrefix(): string
    {
        return $this->url === '' ? $this->slug : $this->url;
    }

    /** Há o que usar? Módulo sem nenhuma funcionalidade pronta não é liberado a novos clientes. */
    public function isAvailable(): bool
    {
        return in_array(true, array_column($this->features, 'available'), true);
    }

    /**
     * Tira do pedido as funcionalidades deste módulo cuja base não está nele.
     * Funcionalidades de outros módulos passam intactas.
     *
     * @param  list<string>  $features
     * @return list<string>
     */
    public function withRequirements(array $features): array
    {
        do {
            $before = count($features);
            $features = array_values(array_filter($features, fn (string $f): bool => ! isset($this->features[$f])
                || $this->features[$f]['requires'] === null
                || in_array($this->features[$f]['requires'], $features, true)));
        } while (count($features) !== $before);

        return $features;
    }

    /**
     * Tira do pedido as funcionalidades deste módulo que exigem funcionalidade de outro módulo (`needs`, ADR 0019)
     * que não está no pedido. Funcionalidades de outros módulos passam intactas.
     *
     * @param  list<string>  $features
     * @return list<string>
     */
    public function withNeeds(array $features): array
    {
        return array_values(array_filter($features, fn (string $f): bool => ! isset($this->features[$f])
            || array_diff($this->features[$f]['needs'], $features) === []));
    }

    public static function fromFile(string $file): self
    {
        $data = require $file;

        if (! is_array($data)) {
            throw new InvalidModuleManifest("{$file} deve retornar um array.");
        }

        return self::fromArray($data, dirname($file));
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data, string $path): self
    {
        $slug = $data['slug'] ?? null;

        if (! is_string($slug) || preg_match('/^[a-z][a-z0-9_]*$/', $slug) !== 1) {
            throw new InvalidModuleManifest("Slug de módulo inválido em {$path}.");
        }

        if (! is_string($data['name'] ?? null) || $data['name'] === '') {
            throw new InvalidModuleManifest("Módulo {$slug}: name é obrigatório.");
        }

        $features = [];
        foreach ($data['features'] ?? [] as $key => $feature) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || ! is_array($feature)) {
                throw new InvalidModuleManifest("Módulo {$slug}: funcionalidade inválida.");
            }

            $features["{$slug}.{$key}"] = [
                'name' => (string) ($feature['name'] ?? $key),
                'default' => (bool) ($feature['default'] ?? false),
                // false = prevista, ainda não construída: o painel não deixa liberar.
                'available' => (bool) ($feature['available'] ?? true),
                // true = ao nascer, liga sozinha em quem já tem o módulo (não é item comercial).
                'essential' => (bool) ($feature['essential'] ?? false),
                // Outra funcionalidade do mesmo módulo sem a qual esta não faz sentido.
                'requires' => isset($feature['requires']) ? "{$slug}.{$feature['requires']}" : null,
                // Funcionalidades de outro módulo (slug completo) sem as quais esta não funciona. ADR 0019.
                'needs' => array_values(array_map(strval(...), (array) ($feature['needs'] ?? []))),
                // Ao nascer, liga em quem tem esta outra funcionalidade (slug completo, pode ser de outro módulo). ADR 0018.
                'inherits' => isset($feature['inherits']) ? (string) $feature['inherits'] : null,
                // Grupo na tela da plataforma (ex.: linha de um cliente). ADR 0018.
                'group' => isset($feature['group']) ? (string) $feature['group'] : null,
            ];
        }

        $dependencies = array_values($data['dependencies'] ?? []);
        foreach ($features as $key => $feature) {
            foreach ($feature['needs'] as $need) {
                $other = strstr($need, '.', true);
                if ($other === false || $other === $slug || ! in_array($other, $dependencies, true) || preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $need) !== 1) {
                    throw new InvalidModuleManifest("Funcionalidade {$key}: needs deve apontar para funcionalidade de um módulo em dependencies.");
                }
            }
        }

        foreach ($features as $key => $feature) {
            if ($feature['requires'] !== null && ($feature['requires'] === $key || ! isset($features[$feature['requires']]))) {
                throw new InvalidModuleManifest("Funcionalidade {$key}: requires aponta para funcionalidade inexistente.");
            }
        }

        $permissions = [];
        foreach ($data['permissions'] ?? [] as $permission => $meta) {
            if (! is_string($permission) || ! is_array($meta)
                || preg_match('/^'.$slug.'\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $permission) !== 1) {
                throw new InvalidModuleManifest("Módulo {$slug}: permissão deve seguir {$slug}.recurso.acao.");
            }

            $feature = isset($meta['feature']) ? "{$slug}.{$meta['feature']}" : null;

            if ($feature !== null && ! isset($features[$feature])) {
                throw new InvalidModuleManifest("Permissão {$permission}: funcionalidade {$feature} não declarada.");
            }

            $permissions[$permission] = [
                'description' => (string) ($meta['description'] ?? $permission),
                'feature' => $feature,
                // true = só Super Adm; não aparece na tela de perfis nem entra em papel do cliente.
                'super_only' => (bool) ($meta['super_only'] ?? false),
            ];
        }

        // Nome antigo => nome novo: o access:sync leva a liberação e os perfis dos clientes para o novo.
        $renamed = [];
        foreach ($data['renamed'] ?? [] as $old => $new) {
            if (! is_string($old) || ! is_string($new) || (! isset($features[$new]) && ! isset($permissions[$new])) || isset($features[$old]) || isset($permissions[$old])) {
                throw new InvalidModuleManifest("Módulo {$slug}: renamed deve apontar de um nome antigo para uma funcionalidade ou permissão deste módulo.");
            }
            $renamed[$old] = $new;
        }

        $url = $data['url'] ?? '';
        if (! is_string($url) || ($url !== '' && preg_match('#^[a-z][a-z0-9_-]*(/[a-z][a-z0-9_-]*)*$#', $url) !== 1)) {
            throw new InvalidModuleManifest("Módulo {$slug}: url deve ser um caminho simples (ex.: operacao/pinhabel).");
        }

        $groups = [];
        foreach ($data['groups'] ?? [] as $key => $group) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || ! is_array($group) || ! is_string($group['name'] ?? null)) {
                throw new InvalidModuleManifest("Módulo {$slug}: grupo inválido.");
            }
            $groups[$key] = ['name' => $group['name'], 'description' => (string) ($group['description'] ?? '')];
        }

        foreach ($features as $key => $feature) {
            if ($feature['group'] !== null && ! isset($groups[$feature['group']])) {
                throw new InvalidModuleManifest("Funcionalidade {$key}: grupo {$feature['group']} não declarado.");
            }
        }

        $parts = [];
        foreach ($data['parts'] ?? [] as $name => $part) {
            if (! is_string($name) || preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1 || ! is_array($part)
                || ! is_string($part['dir'] ?? null) || preg_match('/^[A-Z][A-Za-z0-9]*$/', $part['dir']) !== 1
                || ! is_string($part['url'] ?? null) || preg_match('#^[a-z][a-z0-9_-]*(/[a-z][a-z0-9_-]*)*$#', $part['url']) !== 1) {
                throw new InvalidModuleManifest("Módulo {$slug}: parte inválida (nome, dir e url).");
            }
            $parts[$name] = ['path' => $path.'/'.$part['dir'], 'url' => $part['url'], 'name' => is_string($part['name'] ?? null) ? $part['name'] : $name];
        }

        return new self(
            $slug,
            $data['name'],
            (string) ($data['version'] ?? '0.1.0'),
            $dependencies,
            (bool) ($data['default_enabled'] ?? false),
            $features,
            $permissions,
            $path,
            array_map(strval(...), $data['platform_menu'] ?? []),
            $renamed,
            $url,
            $parts,
            $groups,
        );
    }
}

<?php

namespace App\Core\Modules\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $tenant_id
 * @property int $module_id
 * @property bool $enabled
 * @property-read Module $module
 */
#[Fillable(['module_id', 'enabled', 'settings'])]
class TenantModule extends Model
{
    use BelongsToTenant;

    /**
     * Quantos módulos diferentes estão ligados em algum cliente. Lê só a contagem
     * agregada da plataforma: nenhum dado de cliente sai daqui.
     */
    public static function inUseCount(): int
    {
        $seen = [];

        foreach (Tenant::query()->get() as $tenant) {
            app(TenantContext::class)->run($tenant, function () use (&$seen): void {
                foreach (self::query()->where('enabled', true)->pluck('module_id') as $id) {
                    $seen[$id] = true;
                }
            });
        }

        return count($seen);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'settings' => 'array'];
    }
}

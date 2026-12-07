<?php

namespace App\Core\Platform;

use App\Core\Tenancy\Models\Tenant;

/** Uma mudança de liberação, já calculada, para conferir antes de gravar. */
final readonly class ReleaseChange
{
    /**
     * @param  list<string>  $features  funcionalidades que ficarão ligadas
     * @param  list<string>  $on  o que liga (nomes)
     * @param  list<string>  $off  o que desliga (nomes)
     * @param  string  $fingerprint  estado visto ao conferir; se mudar, a gravação é recusada
     */
    public function __construct(
        public Tenant $tenant,
        public bool $module,
        public array $features,
        public array $on,
        public array $off,
        public string $fingerprint,
    ) {}
}

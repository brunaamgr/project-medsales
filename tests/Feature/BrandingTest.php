<?php

use App\Core\Audit\Models\AuditLog;
use App\Core\Employees\AccessProfiles;
use App\Core\Employees\Profile;
use App\Core\Platform\Models\PlatformAdmin;
use App\Core\Tenancy\Branding;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use App\Shared\Support\Color;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'mychelle');
    $this->enableFeatures($this->a, 'core.inicio_atalhos');
    $this->owner = $this->member($this->a, 'tenant_owner');
    $this->in = fn ($tenant, Closure $fn) => $this->context()->run($tenant, $fn);
    $this->save = fn (array $data, $tenant = null) => $this->put($this->url($tenant ?? $this->a, '/identidade'), ['color' => '#9b514c', ...$data]);
    $this->png = fn (int $w = 200, int $h = 120) => UploadedFile::fake()->image('logo.png', $w, $h);
    $this->profileUser = function (Profile $profile) {
        $user = User::factory()->create();
        ($this->in)($this->a, fn () => Membership::query()->create(['user_id' => $user->id, 'status' => 'active'])->assignRole(app(AccessProfiles::class)->role($profile)));

        return $user;
    };
});

it('calcula contraste e escurece cor ilegível', function () {
    expect(round(Color::contrast('#000000', '#ffffff'), 1))->toBe(21.0)
        ->and(Color::contrast(Color::readableOnWhiteText('#f5d76e'), '#ffffff'))->toBeGreaterThanOrEqual(4.5)
        ->and(Color::readableOnWhiteText('#2563eb'))->toBe('#2563eb')
        ->and(Color::normalize('#ABC'))->toBe('#aabbcc')
        ->and(Color::isValid('red'))->toBeFalse()
        ->and(Color::isValid('#12345'))->toBeFalse();
});

it('cliente sem identidade usa o padrão e o próprio nome', function () {
    $brand = Branding::of($this->a);
    expect($brand->primary())->toBe(Branding::DEFAULT_COLOR)->and($brand->shortName)->toBe('Alfa')->and($brand->logoPath)->toBeNull();
});

it('Super Adm troca cor, nome curto e logo; o tema e o login mudam', function () {
    $this->login($this->a, $this->owner);
    ($this->save)(['short_name' => 'Dra. Alfa', 'logo' => ($this->png)()])->assertSessionHasNoErrors()->assertRedirect();
    $brand = Branding::of($this->a->refresh());

    expect($brand->chosenColor)->toBe('#9b514c')->and($brand->shortName)->toBe('Dra. Alfa')->and($brand->logoPath)->not->toBeNull();
    $this->get($this->url($this->a, '/marca/tema.css'))->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8')->assertSee('--color-brand-600:#9b514c', false);
    $this->get($this->url($this->a, '/marca/logo'))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get($this->url($this->a))->assertSee('Dra. Alfa')->assertSee('/marca/tema.css', false)->assertSee('theme-color', false);

    $this->post($this->url($this->a, '/logout'));
    $this->get($this->url($this->a, '/login'))->assertOk()->assertSee('/marca/logo', false)->assertSee('Alfa');
});

it('o seletor de cor alimenta o campo enviado', function () {
    $this->login($this->a, $this->owner);

    // O seletor não tem name: sem o corMarca, salvar mandava a cor antiga.
    $this->get($this->url($this->a, '/identidade'))->assertOk()
        ->assertSee('x-data="corMarca"', false)->assertSee('x-ref="seletor" @input="doSeletor"', false)
        ->assertSee('name="color"', false)->assertSee('x-ref="texto"', false);
});

it('o logo é regravado como PNG e reduzido', function () {
    $this->login($this->a, $this->owner);
    ($this->save)(['logo' => UploadedFile::fake()->image('grande.jpg', 2000, 1000)])->assertSessionHasNoErrors();
    $file = Storage::disk('local')->get(Branding::of($this->a->refresh())->logoPath);
    $info = getimagesizefromstring($file);

    expect($info['mime'])->toBe('image/png')->and(max($info[0], $info[1]))->toBe(512)->and($info[0])->toBe(512)->and($info[1])->toBe(256);
});

it('recusa arquivo que não é imagem segura', function (Closure $file) {
    $this->login($this->a, $this->owner);
    ($this->save)(['logo' => $file()])->assertSessionHasErrors('logo');
    expect(Branding::of($this->a->refresh())->logoPath)->toBeNull()->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'SVG' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    'texto com nome de PNG' => [fn () => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')],
    'HTML com nome de PNG' => [fn () => UploadedFile::fake()->createWithContent('logo.png', '<html><script>alert(1)</script></html>')],
    'grande demais' => [fn () => UploadedFile::fake()->image('logo.png', 100, 100)->size(1500)],
    'pequena demais' => [fn () => UploadedFile::fake()->image('logo.png', 8, 8)],
    'GIF' => [fn () => UploadedFile::fake()->image('logo.gif', 100, 100)],
]);

it('valida a cor', function (string $color) {
    $this->login($this->a, $this->owner);
    ($this->save)(['color' => $color])->assertSessionHasErrors('color');
})->with(['vermelho', '#12', '#gggggg', '', '#1234567', 'red;}body{display:none']);

it('cor ilegível é ajustada nos botões e o aviso aparece', function () {
    $this->login($this->a, $this->owner);
    ($this->save)(['color' => '#ffe08a'])->assertSessionHas('status', fn ($s) => str_contains($s, 'escurecida'));
    $primary = Branding::of($this->a->refresh())->primary();
    expect(Color::contrast($primary, '#ffffff'))->toBeGreaterThanOrEqual(4.5);
    $this->get($this->url($this->a, '/marca/tema.css'))->assertSee("--color-brand-600:{$primary}", false);
});

it('trocar ou remover o logo apaga o arquivo antigo', function () {
    $this->login($this->a, $this->owner);
    ($this->save)(['logo' => ($this->png)()]);
    $first = Branding::of($this->a->refresh())->logoPath;
    ($this->save)(['logo' => ($this->png)(300, 300)]);
    $second = Branding::of($this->a->refresh())->logoPath;
    expect(Storage::disk('local')->exists($first))->toBeFalse()->and(Storage::disk('local')->exists($second))->toBeTrue();

    ($this->save)(['remove_logo' => 1]);
    expect(Branding::of($this->a->refresh())->logoPath)->toBeNull()->and(Storage::disk('local')->allFiles())->toBe([]);
    $this->get($this->url($this->a, '/marca/logo'))->assertNotFound();
});

it('identidade de um cliente não aparece em outro', function () {
    $this->login($this->a, $this->owner);
    ($this->save)(['short_name' => 'Só Alfa', 'logo' => ($this->png)()]);
    $this->post($this->url($this->a, '/logout'));

    $this->get($this->url($this->b, '/marca/logo'))->assertNotFound();
    $this->get($this->url($this->b, '/marca/tema.css'))->assertSee('--color-brand-600:'.Branding::DEFAULT_COLOR, false);
    $this->get($this->url($this->b, '/login'))->assertDontSee('Só Alfa')->assertDontSee('/marca/logo', false);
    expect(Storage::disk('local')->allFiles())->each->toStartWith("tenants/{$this->a->public_id}/");
});

it('Adm, Comum e papéis antigos não alteram a identidade', function (Closure $make) {
    $this->login($this->a, $make->call($this));
    $this->get($this->url($this->a, '/identidade'))->assertForbidden();
    ($this->save)(['color' => '#000000'])->assertForbidden();
    expect(Branding::of($this->a->refresh())->chosenColor)->toBe(Branding::DEFAULT_COLOR);
})->with([
    'Adm' => [fn () => ($this->profileUser)(Profile::Adm)],
    'Comum' => [fn () => ($this->profileUser)(Profile::Comum)],
    'Administração (antigo)' => [fn () => $this->member($this->a, 'tenant_admin')],
]);

it('a permissão não pode ser dada a Adm', function () {
    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a, '/perfis'))->assertDontSee('Alterar logo e cor');
    $this->put($this->url($this->a, '/perfis'), ['comum' => ['scope' => 'unit', 'permissions' => []], 'adm' => ['scope' => 'tenant', 'permissions' => ['core.branding.manage']]])->assertSessionHasErrors('adm.permissions.0');
});

it('a plataforma altera a identidade do cliente, com auditoria dos dois lados', function () {
    $admin = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $admin->id, 'status' => 'active']);
    $this->post('http://admin.localhost/login', ['login' => $admin->email, 'password' => 'senha-de-teste-123']);
    $base = "http://admin.localhost/clientes/{$this->a->public_id}/identidade";

    $this->get($base)->assertOk()->assertSee('Identidade visual');
    $this->put($base, ['color' => '#2563eb', 'short_name' => 'Pinha', 'logo' => ($this->png)()])->assertSessionHasNoErrors();
    $this->get("{$base}/logo")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get("http://admin.localhost/clientes/{$this->a->public_id}")->assertSee('/identidade/logo', false);
    $this->get('http://admin.localhost/')->assertOk()->assertSee('Alfa')->assertSee('Módulos em uso');

    expect(Branding::of($this->a->refresh())->chosenColor)->toBe('#2563eb')
        ->and(Branding::of($this->b->refresh())->chosenColor)->toBe(Branding::DEFAULT_COLOR);
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => null, 'action' => 'platform.tenant.branding']);
    expect(($this->in)($this->a, fn () => AuditLog::query()->where('action', 'tenant.branding.updated')->count()))->toBe(1);
});

it('logo e tema não existem no host da plataforma nem para host desconhecido', function () {
    $this->login($this->a, $this->owner);
    ($this->save)(['logo' => ($this->png)()])->assertSessionHasNoErrors();
    $this->post($this->url($this->a, '/logout'));
    $this->get('http://admin.localhost/marca/logo')->assertNotFound();
    $this->get('http://admin.localhost/marca/tema.css')->assertNotFound();
    $this->get('http://gama.localhost/marca/tema.css')->assertNotFound();
});

it('Início mostra saudação e os cards permitidos', function () {
    $this->login($this->a, $this->owner);
    $this->get($this->url($this->a))->assertOk()
        ->assertSeeInOrder(['Áreas do sistema', 'Gestão Operacional', 'Equipe', 'Identidade visual', 'Auditoria']);
    $this->post($this->url($this->a, '/logout'));

    // Comum vê a Operação (telas do atendimento), mas não Equipe nem Identidade visual.
    $this->login($this->a, ($this->profileUser)(Profile::Comum));
    $this->get($this->url($this->a))->assertOk()->assertSee('Gestão Operacional')->assertDontSee('Equipe')->assertDontSee('Identidade visual');
});

it('Início sem a Operação não mostra o card dela', function () {
    $user = $this->member($this->b, 'tenant_owner');
    $this->login($this->b, $user);
    $this->get($this->url($this->b))->assertOk()->assertDontSee('Gestão Operacional');
});

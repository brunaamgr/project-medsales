<?php

use App\Core\Audit\Models\AuditLog;
use App\Core\Employees\AccessProfiles;
use App\Core\Employees\FirstAccess;
use App\Core\Employees\Models\FirstAccessToken;
use App\Core\Employees\Profile;
use App\Core\Users\Models\Membership;
use App\Modules\Operacao\Pinhabel\Models\Pessoa;
use Illuminate\Support\Facades\Artisan;

// PB13: operadoras da Pinhabel viram funcionárias sem senha, com link de primeiro acesso. Nomes inventados.

const SENHA_NOVA = 'senha-nova-de-teste-123';

beforeEach(function () {
    $this->syncAccess();
    [$this->a, $this->b] = [$this->tenant('alfa'), $this->tenant('beta')];
    $this->enableOperacao($this->a, 'pinhabel');
    $this->arquivo = exportFalso(['operadores' => [
        ['id' => 'u-o1', 'nome' => 'Carla', 'admin' => true, 'consultora' => 'Carla', 'permissoes' => '{}', 'url_gestao' => 'https://gestao.exemplo.test/carla', 'hash' => 'nao-usar'],
        ['id' => 'u-o2', 'nome' => 'Dani', 'admin' => true, 'consultora' => '', 'permissoes' => '{}', 'url_gestao' => '', 'hash' => 'nao-usar'],
        ['id' => 'u-o3', 'nome' => 'Dânï Souza', 'admin' => false, 'consultora' => null, 'permissoes' => '{}', 'url_gestao' => null, 'hash' => 'nao-usar'],
    ]]);
    $this->equipe = fn (array $opcoes = []) => Artisan::call('pinhabel:importar', ['cliente' => $this->a->subdomain, 'arquivos' => [$this->arquivo], '--equipe' => true, ...$opcoes]);
    $this->achar = fn (string $login, $tenant = null) => $this->context()->run($tenant ?? $this->a, fn () => Membership::query()->with(['user', 'roles'])->where('login', $login)->first());
    $this->entrar = fn (string $login, string $senha, $tenant = null) => $this->post($this->url($tenant ?? $this->a, '/login'), ['login' => $login, 'password' => $senha]);
    $this->link = fn (Membership $m, $tenant = null) => $this->context()->run($tenant ?? $this->a, fn () => app(FirstAccess::class)->issue($m));
});

afterEach(fn () => @unlink($this->arquivo));

it('simula a equipe sem criar ninguém', function () {
    expect(($this->equipe)())->toBe(0);
    $saida = Artisan::output();

    expect($saida)->toContain('SIMULAÇÃO DA EQUIPE')->toContain('carla')->toContain('nada foi gravado')->not->toContain('/primeiro-acesso/')
        ->and(($this->achar)('carla'))->toBeNull()
        ->and($this->context()->run($this->a, fn () => FirstAccessToken::query()->count()))->toBe(0);
});

it('cria as operadoras com nome, login, perfil e consultora, sem senha e com link', function () {
    expect(($this->equipe)(['--gravar' => true]))->toBe(0);
    $saida = Artisan::output();

    expect($saida)->toContain('Carla (carla): http')->toContain('/primeiro-acesso/')->toContain('Equipe concluída.');

    $this->context()->run($this->a, function () {
        $profiles = app(AccessProfiles::class);
        $carla = Membership::query()->with(['user', 'roles'])->where('login', 'carla')->firstOrFail();
        // Nome igual ao do histórico; segundo "Dani" ganha número; acento sai do login.
        expect($carla->user->name)->toBe('Carla')
            ->and($profiles->of($carla))->toBe(Profile::Adm)
            ->and(Membership::query()->where('login', 'dani2')->first()?->user?->name)->toBe('Dânï Souza')
            ->and($profiles->of(Membership::query()->with('roles')->where('login', 'dani2')->firstOrFail()))->toBe(Profile::Comum)
            ->and(Pessoa::query()->where('user_id', $carla->user_id)->firstOrFail()->consultora)->toBeTrue()
            ->and(Pessoa::query()->where('user_id', $carla->user_id)->firstOrFail()->url_gestao)->toBe('https://gestao.exemplo.test/carla')
            ->and(Pessoa::query()->where('consultora', true)->count())->toBe(1)
            ->and(FirstAccessToken::query()->count())->toBe(3)
            ->and(AuditLog::query()->where('action', 'funcionario.primeiro_acesso.gerado')->count())->toBe(3);
    });

    // Sem senha conhecida, não entra; outro cliente segue intacto.
    ($this->entrar)('carla', 'nao-usar');
    $this->assertGuest();
    expect(($this->achar)('carla', $this->b))->toBeNull();
});

it('não duplica quem já está na Equipe', function () {
    ($this->equipe)(['--gravar' => true]);
    expect(($this->equipe)(['--gravar' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('já estava na Equipe')
        ->and($this->context()->run($this->a, fn () => Membership::query()->count()))->toBe(3);
});

it('cria a senha pelo link uma vez só e depois entra', function () {
    ($this->equipe)(['--gravar' => true]);
    $url = ($this->link)(($this->achar)('carla'));

    $this->get($url)->assertOk()->assertSee('Carla')->assertSee('carla');
    $this->post($url, ['password' => 'curta', 'password_confirmation' => 'curta'])->assertSessionHasErrors('password');
    $this->post($url, ['password' => SENHA_NOVA, 'password_confirmation' => SENHA_NOVA])->assertRedirect();

    $this->get($url)->assertNotFound();
    $this->post($url, ['password' => 'outra-senha-de-teste-1', 'password_confirmation' => 'outra-senha-de-teste-1'])->assertNotFound();

    ($this->entrar)('carla', SENHA_NOVA);
    $this->assertAuthenticated();
    expect($this->context()->run($this->a, fn () => AuditLog::query()->where('action', 'funcionario.primeiro_acesso.concluido')->count()))->toBe(1);
});

it('recusa link vencido, cancelado, de outro cliente ou de conta suspensa', function () {
    ($this->equipe)(['--gravar' => true]);
    $carla = ($this->achar)('carla');

    $velho = ($this->link)($carla);
    $novo = ($this->link)($carla);
    $this->get($velho)->assertNotFound();
    $this->get($novo)->assertOk();

    // O mesmo token no endereço de outro cliente não existe.
    $token = basename($novo);
    $this->get($this->url($this->b, "/primeiro-acesso/{$token}"))->assertNotFound();

    $this->context()->run($this->a, fn () => FirstAccessToken::query()->update(['expires_at' => now()->subMinute()]));
    $this->get($novo)->assertNotFound();

    $outro = ($this->link)($carla);
    $this->context()->run($this->a, fn () => Membership::query()->whereKey($carla->id)->update(['status' => 'suspended']));
    $this->get($outro)->assertNotFound();
});

it('gera o link pela Equipe e a troca de senha cancela o link aberto', function () {
    ($this->equipe)(['--gravar' => true]);
    $owner = $this->member($this->a, 'tenant_owner');
    $carla = ($this->achar)('carla');
    $this->login($this->a, $owner);

    $this->post($this->url($this->a, "/equipe/{$carla->public_id}/primeiro-acesso"))
        ->assertRedirect()->assertSessionHas('first_access_url');
    $url = session('first_access_url');
    $this->get($this->url($this->a, "/equipe/{$carla->public_id}"))->assertOk()->assertSee('Link de primeiro acesso');

    $this->put($this->url($this->a, "/equipe/{$carla->public_id}/senha"), ['password' => SENHA_NOVA, 'password_confirmation' => SENHA_NOVA])->assertRedirect();
    auth()->logout();
    $this->get($url)->assertNotFound();
});

it('não gera link para si mesmo nem sem permissão', function () {
    ($this->equipe)(['--gravar' => true]);
    $owner = $this->member($this->a, 'tenant_owner');
    $this->login($this->a, $owner);
    $eu = $this->context()->run($this->a, fn () => Membership::query()->where('user_id', $owner->id)->firstOrFail());
    $this->post($this->url($this->a, "/equipe/{$eu->public_id}/primeiro-acesso"))->assertForbidden();

    auth()->logout();
    $this->post($this->url($this->a, '/equipe/'.($this->achar)('carla')->public_id.'/primeiro-acesso'))->assertRedirect();
    expect($this->context()->run($this->a, fn () => FirstAccessToken::query()->count()))->toBe(3);
});

<?php

namespace App\Core\Employees\Http;

use App\Core\Employees\AccessProfiles;
use App\Core\Employees\EmployeeService;
use App\Core\Employees\FirstAccess;
use App\Core\Tenancy\TenantContext;
use App\Core\Users\Models\Membership;
use App\Core\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** PB13: a pessoa cria a própria senha pelo link; a administração gera o link na Equipe. */
final readonly class FirstAccessController
{
    public function __construct(
        private FirstAccess $firstAccess,
        private EmployeeService $employees,
        private AccessProfiles $profiles,
        private TenantContext $context,
    ) {}

    public function show(string $token): View
    {
        abort_if($this->context->isPlatform(), 404);
        $link = $this->firstAccess->find($token) ?? abort(404);

        return view('auth.first-access', [
            'token' => $token,
            'name' => $link->membership->user?->name,
            'login' => $link->membership->login,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        abort_if($this->context->isPlatform(), 404);
        $this->firstAccess->find($token) ?? abort(404);
        $data = $request->validate(['password' => ['required', 'string', 'max:200', Password::default(), 'confirmed']]);
        $membership = $this->firstAccess->complete($token, $data['password']);

        return redirect()->route('login')->with('status', "Senha criada. Entre com o login {$membership->login} e a senha nova.");
    }

    public function issue(Request $request, Membership $member): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        abort_if($member->status === 'removed', 404);
        abort_unless($this->profiles->canManage($actor, $member), 403);
        abort_if($member->user_id === $actor->id || ! $this->employees->isManaged($member), 403);

        $url = $this->firstAccess->issue($member, $actor);

        return redirect()->route('employees.edit', $member)
            ->with('status', 'Link de primeiro acesso gerado. Ele vale uma vez, por '.FirstAccess::DAYS.' dias; os links anteriores foram cancelados.')
            ->with('first_access_url', $url);
    }
}

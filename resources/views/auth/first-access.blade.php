<x-layouts.guest title="Primeiro acesso">
    <p class="mb-4 text-sm text-stone-600">Olá, <strong>{{ $name }}</strong>. Seu login é <strong>{{ $login }}</strong>. Crie sua senha para entrar.</p>
    <form method="POST" action="{{ route('first-access.store', $token) }}" class="space-y-4">
        @csrf
        <x-field name="password" label="Senha (mínimo de 12 caracteres)" type="password" autocomplete="new-password" required />
        <x-field name="password_confirmation" label="Confirme a senha" type="password" autocomplete="new-password" required />
        <x-button class="w-full">Criar senha</x-button>
    </form>
</x-layouts.guest>

<?php

namespace App\Modules\Operacao\Http\Controllers;

use App\Core\Users\Models\User;
use Illuminate\Http\Request;

trait Concerns
{
    private function actor(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(403);
    }
}

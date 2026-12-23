<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    public function handle(Request $request, Closure $next, ...$permissions)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Non authentifié'
            ], 401);
        }

        // Si l'utilisateur est ADMIN (ou Super ADMIN), il a accès à tout
        if ($user->hasRole('ADMIN')) {
            return $next($request);
        }

        // Vérifier les permissions
        foreach ($permissions as $permission) {
            if (!$user->hasPermission($permission)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Permission non accordée: ' . $permission
                ], 403);
            }
        }

        return $next($request);
    }
}
<?php

namespace App\Http\Middleware;

use App\Models\StoreConfig;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreIsOpen
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Verificar si la tienda está abierta
        if (! StoreConfig::isStoreOpen()) {
            // Si es una petición AJAX, devolver un error JSON
            if ($request->expectsJson() || $request->is('livewire/*')) {
                return response()->json([
                    'error' => 'Tienda cerrada',
                    'message' => 'La tienda está cerrada actualmente. No se pueden realizar pedidos.',
                ], 403);
            }

            // Para peticiones normales, mostrar una página de información
            // en lugar de redirigir para evitar bucles
            return response()->view('store-closed', [
                'message' => StoreConfig::getCurrentConfig()->closureMessageForEmployees(),
            ], 200);
        }

        return $next($request);
    }
}

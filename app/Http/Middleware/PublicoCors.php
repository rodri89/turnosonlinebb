<?php

namespace App\Http\Middleware;

use App\Services\Publico\ReservaPublicaReglas;
use Closure;

/**
 * CORS para la API pública (`/api/publico/...`).
 *
 * A diferencia de Salud360Cors no abre a cualquier origen: solo devuelve `Access-Control-Allow-Origin` cuando el
 * `Origin` del pedido está en `PUBLICO_CORS_ORIGINS` (config/publico.php), y siempre manda `Vary: Origin` para que
 * ningún cache sirva la respuesta de un origen a otro. Va como middleware global (Kernel `$middleware`) para
 * contestar también el preflight OPTIONS, que Laravel responde antes de llegar a las rutas.
 */
class PublicoCors
{
    public function handle($request, Closure $next)
    {
        if (!$request->is('api/publico') && !$request->is('api/publico/*')) {
            return $next($request);
        }
        if ($request->getMethod() === 'OPTIONS') {
            return $this->conCors($request, response('', 204));
        }
        return $this->conCors($request, $next($request));
    }

    private function conCors($request, $response)
    {
        $response->headers->set('Vary', 'Origin', false);
        $origen = (string) $request->headers->get('Origin', '');
        $permitidos = ReservaPublicaReglas::parsearOrigenes(config('publico.cors_origins'));
        if (ReservaPublicaReglas::origenPermitido($origen, $permitidos)) {
            $response->headers->set('Access-Control-Allow-Origin', $origen);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
            $response->headers->set('Access-Control-Max-Age', '86400');
        }
        return $response;
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Límite de pedidos por IP para la API pública (alias `throttle.publico`).
 *
 * Uso: `throttle.publico:<cantidad>,<minutos>,<contador>`, por ejemplo `throttle.publico:5,1,turnos_minuto`.
 *
 * El `throttle` de Laravel 5.8 arma la clave con `dominio|ip`, así que todos los `throttle` de una IP comparten
 * el mismo contador (el del grupo `api`, `throttle:60,1`, incluido). Acá cada contador tiene su propia clave:
 * sha1('publico|' . contador . '|' . ip). Al pasarse responde 429 en JSON con un mensaje en español.
 */
class PublicoThrottle extends ThrottleRequests
{
    /** @var string */
    protected $contador = 'general';

    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $contador = 'general')
    {
        $this->contador = (string) $contador;
        $key = $this->resolveRequestSignature($request);
        $maxAttempts = (int) $maxAttempts;

        if ($this->limiter->tooManyAttempts($key, $maxAttempts)) {
            $retryAfter = $this->getTimeUntilNextRetry($key);
            return response()->json([
                'ok' => false,
                'codigo' => 'limite',
                'mensaje' => 'Hiciste demasiados intentos seguidos. Esperá unos minutos y volvé a probar.',
            ], 429, $this->getHeaders($maxAttempts, 0, $retryAfter));
        }

        $this->limiter->hit($key, $decayMinutes * 60);

        $response = $next($request);

        return $this->addHeaders(
            $response, $maxAttempts,
            $this->calculateRemainingAttempts($key, $maxAttempts)
        );
    }

    protected function resolveRequestSignature($request)
    {
        return sha1('publico|' . $this->contador . '|' . $request->ip());
    }
}

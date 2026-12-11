<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse les anciennes versions de l'application (en-tête X-App-Version) quand MIN_APP_VERSION est défini.
 * Un client sans cet en-tête n'est pas bloqué (les premières versions ne l'envoyaient pas, et les webhooks
 * des prestataires non plus) : l'écran de blocage de l'application reste la première barrière.
 */
class EnforceMinAppVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $min = (string) config('tontine.min_app_version');
        $version = (string) $request->header('X-App-Version');

        if ($min !== '' && $version !== '' && ! $request->is('api/webhooks/*', 'api/config') && version_compare($version, $min, '<')) {
            return response()->json([
                'message' => 'Cette version de l\'application n\'est plus prise en charge. Mettez-la à jour pour continuer.',
                'min_version' => $min,
            ], 426);
        }

        return $next($request);
    }
}

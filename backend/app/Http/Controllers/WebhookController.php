<?php

namespace App\Http\Controllers;

use App\Models\Deposit;
use App\Models\WebhookDelivery;
use App\Services\DepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhooks des prestataires. La signature est vérifiée par un middleware avant d'arriver ici.
 * Le corps n'est jamais cru sur parole : il désigne une transaction, dont l'état réel est relu chez le prestataire.
 * Les prestataires rejouent leurs envois : le traitement est idempotent. En cas d'incertitude (prestataire
 * injoignable), on répond 503 pour qu'il réessaie.
 */
class WebhookController extends Controller
{
    private const RETRY = [DepositService::RESULT_UNVERIFIABLE];

    public function feexpay(Request $request, DepositService $deposits): JsonResponse
    {
        $deliveryId = (string) $request->header('x-feexpay-delivery-id');

        if (WebhookDelivery::query()->where(['provider' => 'feexpay', 'delivery_id' => $deliveryId])->exists()) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        $event = (string) ($request->header('x-feexpay-event') ?: $request->input('event'));
        $reference = (string) ($request->input('reference') ?: $request->input('data.reference'));
        $retry = false;

        if ($reference !== '' && in_array($event, ['transaction.successful', 'transaction.failed'], true)) {
            $retry = $this->reconcile($deposits, $reference);
        }

        if ($retry) {
            return response()->json(['message' => 'Traitement à réessayer.'], 503);
        }

        WebhookDelivery::query()->insertOrIgnore([
            'provider' => 'feexpay', 'delivery_id' => $deliveryId, 'event' => substr($event, 0, 40), 'created_at' => now(),
        ]);

        return response()->json(['received' => true]);
    }

    public function paystack(Request $request, DepositService $deposits): JsonResponse
    {
        if ($request->input('event') !== 'charge.success') {
            return response()->json(['received' => true]);
        }

        $retry = $this->reconcile($deposits, (string) $request->input('data.reference'));

        return $retry
            ? response()->json(['message' => 'Traitement à réessayer.'], 503)
            : response()->json(['received' => true]);
    }

    /** @return bool true si le prestataire doit rejouer l'envoi */
    private function reconcile(DepositService $deposits, string $reference): bool
    {
        $deposit = Deposit::query()->where('provider_reference', $reference)->first();

        if (! $deposit) {
            Log::warning('Webhook : référence inconnue', ['reference' => $reference]);

            return false;
        }

        return in_array($deposits->reconcile($deposit), self::RETRY, true);
    }
}

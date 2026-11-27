<?php

namespace App\Http\Controllers\Webhooks;

use App\Data\WebhookEventData;
use App\Enums\WebhookType;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessPixelforgeWebhookJob;
use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PixelforgeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if ($request->enum('type', WebhookType::class) === WebhookType::Ping) {
            return response()->noContent();
        }

        $event = WebhookEventData::from($request->json()->all());
        $webhookDelivery = WebhookDelivery::find($event->id);
        if ($webhookDelivery !== null) {
            // exists; increment times_received
            $webhookDelivery->fill([
                'times_received' => $webhookDelivery->times_received + 1,
                'attempt' => (int) $request->header('Pixelforge-Delivery-Attempt'),
            ])->save();

            return response()->noContent();
        }
        $webhookDeliver = WebhookDelivery::create([
            'id' => $event->id,
            'type' => $event->type,
            'provider_generation_id' => $event->generation->id,
            'attempt' => (int) $request->header('Pixelforge-Delivery-Attempt'),
            'payload' => $request->json()->all(),
            'received_at' => now(),
        ]);

        dispatch(new ProcessPixelforgeWebhookJob($event->id));

        return response()->noContent();
    }
}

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
        /*
         * Pixelforge can deliver the same event twice at the same moment, so don't check
         * and then insert: two requests could both see no row. Insert first and let the
         * primary key decide. Only the request that created the row queues the event.
         */
        $attempt = (int) $request->header('Pixelforge-Delivery-Attempt');
        $delivery = WebhookDelivery::createOrFirst([
            'id' => $event->id,
        ], [
            'type' => $event->type,
            'provider_generation_id' => $event->generation->id,
            'attempt' => $attempt,
            'payload' => $request->json()->all(),
            'received_at' => now(),
        ]);
        if ($delivery->wasRecentlyCreated) {
            dispatch(new ProcessPixelforgeWebhookJob($event->id));
        } else {
            WebhookDelivery::whereKey($event->id)->increment('times_received', 1, [
                'attempt' => $attempt,
            ]);
        }

        return response()->noContent();
    }
}

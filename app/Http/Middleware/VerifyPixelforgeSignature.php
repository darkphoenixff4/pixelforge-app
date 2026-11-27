<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPixelforgeSignature
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $webhookSecret = config('services.pixelforge.webhook_secret');
        if (blank($webhookSecret)) {
            abort(Response::HTTP_BAD_REQUEST, 'Webhook secret is not set.');
        }
        $pixelforgeSignature = $request->header('Pixelforge-Signature');
        if ($pixelforgeSignature === null) {
            abort(Response::HTTP_BAD_REQUEST, 'Pixelforge signature is not set.');
        }
        $payload = $request->getContent();
        $signature = [];
        foreach (str($pixelforgeSignature)->explode(',') as $part) {
            [$key, $value] = str($part)->explode('=')->pad(2, '')->toArray();
            $signature[$key] = $value;
        }
        $timestamp = (int) ($signature['t'] ?? 0);
        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $webhookSecret);
        if (! hash_equals($expected, $signature['v1'] ?? '') || abs(now()->getTimestamp() - $timestamp) > 300) {
            abort(Response::HTTP_BAD_REQUEST, 'Invalid Pixelforge signature.');
        }

        return $next($request);
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Klien tipis Midtrans: Snap, cek status, refund. Tanpa SDK resmi.
 * ponytail: sandbox/production cuma beda host; tambah method kalau butuh produk lain.
 */
class Midtrans
{
    public static function enabled(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    public static function charge(int $amount, string $orderId, string $finishUrl): ?array
    {
        return self::call('POST', self::snapBase().'/v1/transactions', [
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $amount],
            'callbacks' => ['finish' => $finishUrl],
        ]);
    }

    public static function status(string $orderId): ?array
    {
        return self::call('GET', self::base().'/v2/'.rawurlencode($orderId).'/status');
    }

    public static function refund(string $orderId, int $amount, string $reason): ?array
    {
        return self::call('POST', self::base().'/v2/'.rawurlencode($orderId).'/refund', [
            'refund_key' => 'refund-'.$orderId,
            'amount' => $amount,
            'reason' => $reason,
        ]);
    }

    private static function call(string $method, string $url, array $body = []): ?array
    {
        $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()
            ->send($method, $url, $body ? ['json' => $body] : []);

        return $response->successful() ? $response->json() : null;
    }

    private static function base(): string
    {
        return config('services.midtrans.production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    private static function snapBase(): string
    {
        return config('services.midtrans.production')
            ? 'https://app.midtrans.com/snap'
            : 'https://app.sandbox.midtrans.com/snap';
    }
}

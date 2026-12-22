<?php

namespace App\Http\Controllers;

use App\Models\RestockRequest;
use App\Support\Midtrans;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pembayaran pesanan lewat Midtrans Snap.
 *
 * "Uang ditahan" = paymentStatus di database, bukan dana sungguhan: gateway
 * langsung mencairkan ke merchant, jadi hold/release hanya pembukuan.
 * status: unpaid → pending → held → released | refunded | failed
 */
class PaymentController extends Controller
{
    // [TAG: PAY_CHARGE]
    public function charge(Request $request, $id)
    {
        $order = RestockRequest::find($id);
        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }
        if (! $this->canPay($request->user(), $order)) {
            return response()->json(['message' => 'Pesanan ini bukan milik gerai Anda.'], 403);
        }
        if (in_array($order->paymentStatus, ['held', 'released'], true)) {
            return response()->json(['paymentStatus' => $order->paymentStatus]);
        }
        if (! Midtrans::enabled()) {
            return response()->json(['message' => 'Kunci Midtrans belum diisi.'], 503);
        }

        // Tombol bayar ditekan ulang: cek dulu ke Midtrans sebelum bikin transaksi baru.
        if ($order->paymentStatus === 'pending') {
            $this->sync($order);
            if (in_array($order->paymentStatus, ['held', 'released'], true)) {
                return response()->json(['paymentStatus' => $order->paymentStatus]);
            }
        }

        $snap = Midtrans::charge(
            (int) $order->total,
            // Midtrans menolak order_id yang sudah dipakai, termasuk transaksi yang kedaluwarsa.
            $order->paymentOrderId = ($order->receiptId ?: (string) $order->id).'-'.Str::lower(Str::random(6)),
            (string) config('services.midtrans.finish_url'),
        );
        if (! $snap || empty($snap['redirect_url'])) {
            return response()->json(['message' => 'Gagal membuat transaksi Midtrans.'], 502);
        }

        $order->paymentStatus = 'pending';
        $order->paymentUrl = $snap['redirect_url'];
        $order->save();

        return response()->json(['paymentStatus' => 'pending', 'redirectUrl' => $order->paymentUrl]);
    }

    /**
     * Baca status terbaru dari Midtrans (juga jadi fallback saat webhook tidak sampai).
     */
    // [TAG: PAY_STATUS]
    public function status(Request $request, $id)
    {
        $order = RestockRequest::find($id);
        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }
        if (! $this->canPay($request->user(), $order)) {
            return response()->json(['message' => 'Pesanan ini bukan milik gerai Anda.'], 403);
        }
        if (! in_array($order->paymentStatus, ['held', 'released', 'refunded'], true) && $order->paymentOrderId) {
            $this->sync($order);
        }

        return response()->json(['paymentStatus' => $order->paymentStatus]);
    }

    /**
     * Webhook Midtrans. Publik, jadi signature wajib valid.
     */
    // [TAG: PAY_NOTIFICATION]
    public function notification(Request $request)
    {
        $data = $request->all();
        $signature = hash('sha512', ($data['order_id'] ?? '')
            .($data['status_code'] ?? '')
            .($data['gross_amount'] ?? '')
            .config('services.midtrans.signature_key'));

        if (! hash_equals($signature, (string) ($data['signature_key'] ?? ''))) {
            return response()->json(['message' => 'Signature tidak valid.'], 403);
        }

        $order = RestockRequest::where('paymentOrderId', $data['order_id'] ?? '')->first()
            ?? RestockRequest::where('receiptId', $data['order_id'] ?? '')->first();
        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }
        if ((int) $order->total !== (int) round((float) ($data['gross_amount'] ?? 0))) {
            return response()->json(['message' => 'Nominal tidak cocok.'], 422);
        }

        $this->apply($order, (string) ($data['transaction_status'] ?? ''), $data['transaction_id'] ?? null, $data['payment_type'] ?? null);

        return response()->json(['ok' => true]);
    }

    // [TAG: PAY_SYNC]
    private function sync(RestockRequest $order): void
    {
        $status = Midtrans::status($order->paymentOrderId ?: ($order->receiptId ?: (string) $order->id));
        if ($status) {
            $this->apply($order, (string) ($status['transaction_status'] ?? ''), $status['transaction_id'] ?? null, $status['payment_type'] ?? null);
        }
    }

    // [TAG: PAY_APPLY]
    private function apply(RestockRequest $order, string $status, ?string $transactionId, ?string $paymentType = null): void
    {
        if (in_array($order->paymentStatus, ['released', 'refunded'], true)) {
            return; // idempotent: notifikasi berulang diabaikan
        }

        $next = match ($status) {
            'settlement', 'capture' => 'held',
            'pending' => 'pending',
            'refund' => 'refunded',
            'deny', 'cancel', 'expire', 'failure' => 'failed',
            default => null,
        };
        if (! $next) {
            return;
        }

        $order->paymentStatus = $next;
        if ($next === 'held') {
            $order->paidAt = now()->toISOString();
            $order->paymentRef = $transactionId;
            // Metode sebenarnya (qris, bank_transfer, gopay, ...) baru diketahui di sini.
            if ($paymentType) {
                $order->method = $paymentType;
            }
        }
        $order->save();
    }

    // [TAG: PAY_CAN_PAY]
    private function canPay($user, RestockRequest $order): bool
    {
        return $user->role === 'admin' || (string) $user->storeId === (string) $order->storeId;
    }
}

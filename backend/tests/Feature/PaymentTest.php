<?php

namespace Tests\Feature;

use App\Models\RestockRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.midtrans.server_key' => 'SB-Mid-server-test',
            'services.midtrans.signature_key' => 'sig-secret',
            'services.midtrans.production' => false,
        ]);
        foreach ([User::class, Store::class, RestockRequest::class] as $model) {
            $model::query()->delete();
        }
    }

    public function test_staff_pays_then_admin_approval_releases_the_hold(): void
    {
        [$order, $staffToken, $adminToken] = $this->order();

        Http::fake(['app.sandbox.midtrans.com/*' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token',
        ], 201)]);

        $this->withToken($staffToken)->postJson("/api/dashboard/requests/{$order['id']}/pay")
            ->assertOk()
            ->assertJsonPath('paymentStatus', 'pending')
            ->assertJsonPath('redirectUrl', 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token');

        $this->assertSame('pending', RestockRequest::find($order['id'])->paymentStatus);

        $this->notify($order['receiptId'], 'settlement', 'trx-1')->assertOk();
        $this->assertSame('held', RestockRequest::find($order['id'])->paymentStatus);
        $this->assertSame('qris', RestockRequest::find($order['id'])->method);

        $this->withToken($adminToken)->postJson("/api/dashboard/requests/{$order['id']}/approve", [
            'expires' => '2027-01-31',
        ])->assertOk();

        $this->assertSame('released', RestockRequest::find($order['id'])->paymentStatus);
    }

    public function test_admin_cannot_approve_an_unpaid_order(): void
    {
        [$order, , $adminToken] = $this->order();

        $this->withToken($adminToken)->postJson("/api/dashboard/requests/{$order['id']}/approve", [
            'expires' => '2027-01-31',
        ])->assertStatus(400);
    }

    public function test_bad_signature_is_rejected_and_duplicate_notification_is_harmless(): void
    {
        [$order] = $this->order();

        $this->postJson('/api/payments/notification', [
            'order_id' => $order['receiptId'],
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'palsu',
        ])->assertStatus(403);

        $this->notify($order['receiptId'], 'settlement', 'trx-1')->assertOk();
        $this->notify($order['receiptId'], 'settlement', 'trx-1')->assertOk();

        $this->assertSame('held', RestockRequest::find($order['id'])->paymentStatus);
    }

    public function test_rejecting_a_paid_order_refunds_it(): void
    {
        [$order, $staffToken, $adminToken] = $this->order();

        Http::fake(['app.sandbox.midtrans.com/*' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token',
        ], 201)]);
        $this->withToken($staffToken)->postJson("/api/dashboard/requests/{$order['id']}/pay")->assertOk();
        $this->notify($order['receiptId'], 'settlement', 'trx-1')->assertOk();

        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '200'], 200)]);
        $this->withToken($adminToken)->postJson("/api/dashboard/requests/{$order['id']}/reject")->assertOk();

        $this->assertSame('refunded', RestockRequest::find($order['id'])->paymentStatus);
        $this->assertSame('Ditolak', RestockRequest::find($order['id'])->status);
    }

    public function test_staff_cannot_pay_another_stores_order(): void
    {
        [, $staffToken] = $this->order();
        $other = Store::create(['name' => 'Gerai Lain', 'location' => 'B', 'status' => 'Disetujui', 'ownerEmail' => 'lain@example.com']);
        $foreign = RestockRequest::create([
            'storeId' => (string) $other->id,
            'total' => 10000,
            'status' => 'Diajukan',
            'receiptId' => 'ORD-LAIN-1',
            'paymentStatus' => 'unpaid',
        ]);

        $this->withToken($staffToken)->postJson("/api/dashboard/requests/{$foreign->id}/pay")->assertStatus(403);
    }

    public function test_paying_twice_uses_a_fresh_midtrans_order_id(): void
    {
        [$order, $staffToken] = $this->order();

        Http::fake(['app.sandbox.midtrans.com/*' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token',
        ], 201)]);

        $this->withToken($staffToken)->postJson("/api/dashboard/requests/{$order['id']}/pay")->assertOk();
        $this->withToken($staffToken)->postJson("/api/dashboard/requests/{$order['id']}/pay")->assertOk();

        $ids = [];
        Http::assertSent(function ($request) use (&$ids) {
            if ($request->method() !== 'POST') {
                return true; // sync ke /status bukan pembuatan transaksi
            }
            $ids[] = json_decode($request->body(), true)['transaction_details']['order_id'] ?? null;

            return true;
        });

        $this->assertCount(2, $ids);
        $this->assertNotSame($ids[0], $ids[1]);
        $this->assertStringStartsWith($order['receiptId'].'-', $ids[1]);

        // Webhook memakai order_id Midtrans, bukan receiptId mentah.
        $this->postJson('/api/payments/notification', $this->payload($ids[1], 'settlement'))->assertOk();
        $this->assertSame('held', RestockRequest::find($order['id'])->paymentStatus);
    }

    public function test_payment_status_pulls_the_latest_state_from_midtrans(): void
    {
        [$order, $staffToken] = $this->order();

        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token',
            ], 201),
            'api.sandbox.midtrans.com/*' => Http::response([
                'transaction_status' => 'settlement',
                'transaction_id' => 'trx-9',
                'payment_type' => 'qris',
                'gross_amount' => '50000.00',
            ]),
        ]);

        $this->withToken($staffToken)->postJson("/api/dashboard/requests/{$order['id']}/pay")->assertOk();

        $this->withToken($staffToken)->getJson("/api/dashboard/requests/{$order['id']}/payment")
            ->assertOk()
            ->assertJsonPath('paymentStatus', 'held');
    }

    /** @return array{0: array, 1: string, 2: string} */
    private function order(): array
    {
        $store = Store::create([
            'name' => 'Gerai Bayar',
            'location' => 'Ubud',
            'status' => 'Disetujui',
            'ownerEmail' => 'bayar@example.com',
        ]);
        User::create([
            'name' => 'Sari',
            'email' => 'bayar@example.com',
            'password' => 'secret1',
            'role' => 'staff',
            'storeId' => (string) $store->id,
        ]);
        User::create([
            'name' => 'Administrator',
            'email' => 'admin@helcobali.id',
            'password' => 'admin123',
            'role' => 'admin',
            'storeId' => null,
        ]);

        $staffToken = $this->postJson('/api/dashboard/login', ['email' => 'bayar@example.com', 'password' => 'secret1'])
            ->assertOk()->json('token');
        $adminToken = $this->postJson('/api/dashboard/login', ['email' => 'admin@helcobali.id', 'password' => 'admin123'])
            ->assertOk()->json('token');

        $order = $this->withToken($staffToken)->postJson('/api/dashboard/requests', [
            'customer' => 'Budi',
            'method' => 'QRIS',
            'total' => 50000,
            'lines' => [['productId' => 'p1', 'qty' => 2, 'price' => 25000]],
        ])->assertCreated()->json('requests.0');

        return [$order, $staffToken, $adminToken];
    }

    private function notify(string $orderId, string $status, string $transactionId)
    {
        $payload = $this->payload($orderId, $status);
        $payload['transaction_id'] = $transactionId;

        return $this->postJson('/api/payments/notification', $payload);
    }

    private function payload(string $orderId, string $status): array
    {
        $payload = [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'transaction_status' => $status,
            'transaction_id' => 'trx-1',
            'payment_type' => 'qris',
        ];
        $payload['signature_key'] = hash('sha512', $orderId.'200'.'50000.00'.'sig-secret');

        return $payload;
    }
}

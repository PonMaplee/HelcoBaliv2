<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Store;
use App\Models\User;
use Tests\TestCase;

class ChatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([User::class, Store::class, ChatMessage::class] as $model) {
            $model::query()->delete();
        }
    }

    public function test_staff_and_admin_exchange_messages(): void
    {
        $store = Store::create([
            'name' => 'Gerai Chat',
            'location' => 'Ubud',
            'status' => 'Disetujui',
            'ownerEmail' => 'chat@example.com',
        ]);
        User::create([
            'name' => 'Administrator',
            'email' => 'admin@helcobali.id',
            'password' => 'admin123',
            'role' => 'admin',
            'storeId' => null,
        ]);
        User::create([
            'name' => 'Sari',
            'email' => 'chat@example.com',
            'password' => 'secret1',
            'role' => 'staff',
            'storeId' => (string) $store->id,
        ]);

        $staffToken = $this->postJson('/api/dashboard/login', [
            'email' => 'chat@example.com',
            'password' => 'secret1',
        ])->assertOk()->json('token');
        $adminToken = $this->postJson('/api/dashboard/login', [
            'email' => 'admin@helcobali.id',
            'password' => 'admin123',
        ])->assertOk()->json('token');

        $storeId = (string) $store->id;

        $this->withToken($staffToken)->postJson("/api/dashboard/chats/{$storeId}/messages", [
            'body' => 'Halo admin, pesanan sudah dikirim?',
        ])->assertCreated();

        $this->withToken($adminToken)->getJson('/api/dashboard/chats')->assertJsonPath('unread', 1);

        $messages = $this->withToken($adminToken)->getJson("/api/dashboard/chats/{$storeId}/messages");
        $messages->assertOk();
        $messages->assertJsonPath('messages.0.body', 'Halo admin, pesanan sudah dikirim?');
        $messages->assertJsonPath('messages.0.fromRole', 'staff');

        $this->withToken($adminToken)->postJson("/api/dashboard/chats/{$storeId}/messages", [
            'body' => 'Sudah dikirim kemarin.',
        ])->assertCreated();

        $this->withToken($adminToken)->getJson('/api/dashboard/chats')->assertJsonPath('unread', 0);
        $this->withToken($staffToken)->getJson('/api/dashboard/chats')->assertJsonPath('unread', 1);
    }

    public function test_staff_cannot_message_another_store(): void
    {
        $mine = Store::create(['name' => 'Gerai A', 'location' => 'A', 'status' => 'Disetujui', 'ownerEmail' => 'a@example.com']);
        $other = Store::create(['name' => 'Gerai B', 'location' => 'B', 'status' => 'Disetujui', 'ownerEmail' => 'b@example.com']);
        User::create([
            'name' => 'Sari',
            'email' => 'a@example.com',
            'password' => 'secret1',
            'role' => 'staff',
            'storeId' => (string) $mine->id,
        ]);

        $staffToken = $this->postJson('/api/dashboard/login', [
            'email' => 'a@example.com',
            'password' => 'secret1',
        ])->assertOk()->json('token');

        $this->withToken($staffToken)->postJson('/api/dashboard/chats/'.(string) $other->id.'/messages', [
            'body' => 'nyusup',
        ])->assertForbidden();
    }

    public function test_staff_can_send_an_image_message(): void
    {
        $store = Store::create(['name' => 'Gerai Foto', 'location' => 'Ubud', 'status' => 'Disetujui', 'ownerEmail' => 'foto@example.com']);
        User::create([
            'name' => 'Sari', 'email' => 'foto@example.com', 'password' => 'secret1',
            'role' => 'staff', 'storeId' => (string) $store->id,
        ]);
        $token = $this->postJson('/api/dashboard/login', ['email' => 'foto@example.com', 'password' => 'secret1'])
            ->assertOk()->json('token');
        $image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

        $this->withToken($token)->postJson('/api/dashboard/chats/'.(string) $store->id.'/messages', [
            'body' => '',
            'image' => $image,
        ])->assertCreated()->assertJsonPath('message.image', $image)->assertJsonPath('message.body', '');

        $this->withToken($token)->getJson('/api/dashboard/chats')
            ->assertJsonPath('threads.0.lastMessage', '📷 Foto');
    }

    public function test_empty_or_non_image_message_is_rejected(): void
    {
        $store = Store::create(['name' => 'Gerai Kosong', 'location' => 'A', 'status' => 'Disetujui', 'ownerEmail' => 'kosong@example.com']);
        User::create([
            'name' => 'Sari', 'email' => 'kosong@example.com', 'password' => 'secret1',
            'role' => 'staff', 'storeId' => (string) $store->id,
        ]);
        $token = $this->postJson('/api/dashboard/login', ['email' => 'kosong@example.com', 'password' => 'secret1'])
            ->assertOk()->json('token');
        $url = '/api/dashboard/chats/'.(string) $store->id.'/messages';

        $this->withToken($token)->postJson($url, ['body' => '   '])->assertStatus(400);
        $this->withToken($token)->postJson($url, ['image' => 'data:text/html;base64,PHNjcmlwdD4='])->assertStatus(400);
    }
}

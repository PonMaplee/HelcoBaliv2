<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\Store;
use Illuminate\Http\Request;

/**
 * Chat 1-lawan-1 antara staf gerai dan admin pusat.
 * Thread ditandai oleh storeId; admin melihat semua gerai, staf hanya gerainya.
 */
class ChatController extends Controller
{
    // [TAG: CHAT_THREADS]
    public function threads(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';

        $stores = $isAdmin
            ? Store::where('status', 'Disetujui')->orderBy('name')->get()
            : collect(Store::find($user->storeId) ? [Store::find($user->storeId)] : []);

        $storeIds = $stores->map(fn ($store) => (string) $store->id)->all();
        $messages = $storeIds === []
            ? collect()
            : ChatMessage::whereIn('storeId', $storeIds)->orderBy('createdAt', 'desc')->get();

        $threads = [];
        foreach ($stores as $store) {
            $sid = (string) $store->id;
            $thread = $messages->filter(fn ($message) => (string) $message->storeId === $sid);
            $last = $thread->first();
            $unread = $isAdmin
                ? $thread->where('fromRole', 'staff')->where('read', false)->count()
                : $thread->where('fromRole', 'admin')->where('read', false)->count();

            $threads[] = [
                'storeId' => $sid,
                'storeName' => $store->name,
                'lastMessage' => $last ? ($last->body ?: '📷 Foto') : null,
                'fromRole' => $last ? $last->fromRole : null,
                'createdAt' => $last ? $last->createdAt : null,
                'unread' => $unread,
            ];
        }

        $unreadTotal = $isAdmin
            ? $messages->where('fromRole', 'staff')->where('read', false)->count()
            : $messages->where('fromRole', 'admin')->where('read', false)->count();

        return response()->json([
            'threads' => $threads,
            'unread' => $unreadTotal,
        ]);
    }

    // [TAG: CHAT_MESSAGES]
    public function messages(Request $request, $storeId)
    {
        $user = $request->user();
        $store = Store::find($storeId);
        if (! $store) {
            return response()->json(['message' => 'Gerai tidak ditemukan.'], 404);
        }
        if ($user->role !== 'admin' && (string) $user->storeId !== (string) $storeId) {
            abort(403, 'Admin only');
        }

        $messages = ChatMessage::where('storeId', (string) $storeId)->orderBy('createdAt', 'asc')->get();

        $incomingRole = $user->role === 'admin' ? 'staff' : 'admin';
        ChatMessage::where('storeId', (string) $storeId)
            ->where('fromRole', $incomingRole)
            ->where('read', false)
            ->update(['read' => true]);

        return response()->json([
            'store' => $store,
            'messages' => $messages->values(),
        ]);
    }

    // [TAG: CHAT_SEND]
    public function send(Request $request, $storeId)
    {
        $user = $request->user();
        $data = $request->validate([
            'body' => 'nullable|string|max:1000',
            // ponytail: gambar disimpan base64 di Mongo; Render free tidak punya disk permanen.
            // Pindah ke object storage kalau gambar sudah banyak.
            'image' => ['nullable', 'string', 'max:2000000', 'regex:/^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+\/=\r\n]+$/'],
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' && empty($data['image'])) {
            return response()->json(['message' => 'Pesan kosong.'], 400);
        }

        $store = Store::find($storeId);
        if (! $store) {
            return response()->json(['message' => 'Gerai tidak ditemukan.'], 404);
        }
        if ($user->role !== 'admin' && (string) $user->storeId !== (string) $storeId) {
            abort(403, 'Admin only');
        }

        $message = ChatMessage::create([
            'storeId' => (string) $storeId,
            'senderId' => (string) $user->id,
            'fromRole' => $user->role,
            'body' => $body,
            'image' => $data['image'] ?? null,
            'read' => false,
            'createdAt' => now()->toISOString(),
        ]);

        return response()->json(['message' => $message], 201);
    }
}

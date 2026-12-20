<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->latest()->paginate(20),
            'unreadCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $user = $request->user();
        $unreadCount = $user->unreadNotifications()->count();
        $latestId = $user->notifications()->latest()->value('id');
        $payload = [
            'unread_count' => $unreadCount,
            'latest_id' => $latestId,
        ];

        if ($request->boolean('include_items')) {
            $roleCode = $user->role?->code;
            $payload['items'] = $user->notifications()->latest()->limit(30)->get()->map(function ($notification) use ($roleCode): array {
                $reportId = $notification->data['report_id'] ?? null;
                $openUrl = $notification->data['url'] ?? route('dashboard');
                if ($reportId) {
                    if ($roleCode === 'verifikator_pusat') {
                        $openUrl = route('verification.show', $reportId);
                    } elseif ($roleCode === 'pimpinan_kementan') {
                        $openUrl = route('monitoring.show', $reportId);
                    }
                }

                return [
                    'id' => $notification->id,
                    'title' => strtoupper((string) ($notification->data['title'] ?? 'NOTIFIKASI SITERA')),
                    'ticket' => (string) ($notification->data['ticket'] ?? 'SITERA'),
                    'message' => (string) ($notification->data['message'] ?? ''),
                    'date' => $notification->created_at?->format('d/m/Y') ?? '',
                    'time_wib' => ($notification->created_at?->format('H:i') ?? '').' WIB',
                    'is_unread' => $notification->read_at === null,
                    'open_url' => $openUrl,
                    'read_url' => route('notifications.read', $notification->id),
                ];
            })->values()->all();
        }

        return response()->json($payload)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function markRead(Request $request, string $notification): RedirectResponse|JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => $request->user()->unreadNotifications()->count(),
            ]);
        }

        return redirect()->route('notifications.index')->with('status', 'Notifikasi ditandai sudah dibaca.');
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotifikasiController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'status' => ['nullable', 'in:belum_dibaca,semua'],
        ]);
        $belumDibaca = ($filter['status'] ?? 'belum_dibaca') === 'belum_dibaca';
        $prefix = $request->user()->isAdmin() ? 'admin' : 'komunitas';
        $notifikasi = $belumDibaca
            ? $request->user()->unreadNotifications()->latest()->paginate(15)->withQueryString()
            : $request->user()->notifications()->latest()->paginate(15)->withQueryString();

        $notifikasi->through(function ($item) {
            $item->tautan_aman = $this->tautanAman($item->data['url'] ?? null);

            return $item;
        });

        return view('notifikasi.index', [
            'notifikasi' => $notifikasi,
            'belumDibaca' => $belumDibaca,
            'routePrefix' => $prefix,
        ]);
    }

    public function baca(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function bacaSemua(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    private function tautanAman(mixed $tautan): ?string
    {
        if (! is_string($tautan) || $tautan === '') {
            return null;
        }

        $tujuan = parse_url($tautan);
        $asal = parse_url(config('app.url'));

        if (! is_array($tujuan)) {
            return null;
        }

        if (! isset($tujuan['scheme'], $tujuan['host'])) {
            return str_starts_with($tautan, '/') && ! str_starts_with($tautan, '//') ? $tautan : null;
        }

        if (! in_array(strtolower($tujuan['scheme']), ['http', 'https'], true)
            || strtolower($tujuan['host']) !== strtolower($asal['host'] ?? '')) {
            return null;
        }

        return $tautan;
    }
}

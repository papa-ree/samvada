<?php

use Bale\Samvada\Http\Controllers\MediaController;
use Bale\Samvada\Livewire\Pages\Inbox\Index;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])
    ->get('samvada/inbox', Index::class)
    ->name('samvada.inbox')
    ->middleware('can:samvada.read');

Route::middleware(['web', 'auth', 'can:samvada.read'])
    ->get('samvada/media/{message}', MediaController::class)
    ->name('samvada.media');

// GOWA: tanpa sesi login, jadi akses diverifikasi signature.
// `{filename}` wajib ada di akhir: GOWA menentukan jenis berkas dari ekstensi
// segmen terakhir URL, bukan dari Content-Type.
Route::middleware(['web', 'signed'])
    ->get('samvada/media/{message}/signed/{filename}', [MediaController::class, 'signed'])
    ->name('samvada.media.signed');

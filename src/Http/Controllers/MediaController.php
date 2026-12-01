<?php

namespace Bale\Samvada\Http\Controllers;

use Bale\Samvada\Models\Message;
use Bale\Samvada\Support\Media;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Menyajikan media chat. Dua pintu: admin yang login dan URL bertanda tangan
 * berumur pendek untuk GOWA saat mengirim media.
 */
class MediaController
{
    public function __invoke(string $message)
    {
        return $this->stream($message);
    }

    public function signed(string $message)
    {
        return $this->stream($message);
    }

    protected function stream(string $id)
    {
        $message = Message::findOrFail($id);

        abort_unless($message->hasStoredMedia(), 404);

        // Satu GET saja: exists() dan response() masing-masing memicu HEAD, dan
        // HEAD ke MinIO bisa gagal sesekali walau GET-nya sehat.
        $stream = Storage::disk(Media::disk())->readStream($message->media['path']);

        // 410: barisnya ada, berkasnya sudah dipurge atau MinIO tidak menjawab.
        abort_unless(is_resource($stream), 410);

        $mime = (string) ($message->media['mime'] ?? 'application/octet-stream');
        $name = (string) ($message->media['name'] ?? 'media');

        return response()->stream(fn () => fpassthru($stream), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                str_starts_with($mime, 'image/') ? 'inline' : 'attachment',
                $name,
                Str::ascii($name),
            ),
            'X-Content-Type-Options' => 'nosniff',
            // Isi berkas tidak pernah berubah, jadi browser boleh menyimpannya
            // alih-alih meminta ulang lewat Laravel setiap kali panel dibuka.
            'Cache-Control' => 'private, max-age=604800, immutable',
        ]);
    }
}

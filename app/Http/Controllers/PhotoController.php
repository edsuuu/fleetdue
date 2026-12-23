<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\InspectionPhoto;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A foto fica fora da pasta pública: só esta rota, com login, entrega o arquivo.
 */
final class PhotoController
{
    public function show(InspectionPhoto $photo): StreamedResponse
    {
        $disk = Storage::disk('local');

        abort_unless($disk->exists($photo->path), 404);

        return $disk->response($photo->path, sprintf('vistoria-%d.jpg', $photo->id), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

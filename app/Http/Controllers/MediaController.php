<?php

namespace App\Http\Controllers;

use App\Models\UserPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    /**
     * Stream a private photo.
     *
     * The URL is signed, short-lived and bound to the member it was issued
     * to, so it is useless when copied to another account or after expiry.
     * Whether that member may see the photo was decided when the URL was issued.
     */
    public function photo(Request $request, UserPhoto $photo, string $variant): StreamedResponse
    {
        abort_unless($request->query('viewer') === $request->user()->id, 403);

        $path = $variant === 'full' ? $photo->path : $photo->thumbnail_path;
        $disk = Storage::disk($photo->disk);

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}

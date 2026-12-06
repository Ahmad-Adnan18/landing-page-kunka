<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ImageService;
use App\Support\ValidationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Handles inline image uploads from the admin rich-text editor.
 */
class MediaUploadController extends Controller
{
    /**
     * Store an uploaded image compressed as WebP and return its public URL.
     */
    public function store(Request $request, ImageService $images): JsonResponse
    {
        $request->validate(
            ['image' => ValidationRules::imageUpload(required: true)],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        $path = $images->storeAsWebp($request->file('image'), 'news-inline', maxWidth: 1400);

        return response()->json([
            'path' => $path,
            'url' => Storage::url($path),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Video;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages YouTube activity videos shown on the home page.
 */
class VideoController extends Controller
{
    public function index(Request $request): Response
    {
        $videos = Video::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Video $video) => [
                'id' => $video->id,
                'title' => $video->title,
                'youtube_url' => $video->youtube_url,
                'youtube_id' => $video->youtubeId(),
                'thumbnail_url' => $video->thumbnailUrl(),
                'sort_order' => $video->sort_order,
                'is_visible' => $video->is_visible,
            ]);

        return Inertia::render('admin/Videos', [
            'videos' => $videos,
            'isSuperadmin' => $request->user()->hasRole('superadmin'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateVideo($request);
        Video::query()->create($validated);

        return back()->with('success', 'Video YouTube berhasil ditambahkan.');
    }

    public function update(Request $request, Video $video): RedirectResponse
    {
        $validated = $this->validateVideo($request);
        $video->update($validated);

        return back()->with('success', 'Video YouTube berhasil diperbarui.');
    }

    public function destroy(Request $request, Video $video): RedirectResponse
    {
        if (! $request->user()->hasRole('superadmin') && $video->is_visible) {
            abort(403, 'Editor hanya dapat menghapus video yang disembunyikan terlebih dahulu.');
        }

        $video->delete();

        return back()->with('success', 'Video berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateVideo(Request $request): array
    {
        return $request->validate(
            [
                'title' => ['required', 'string', 'max:150'],
                'youtube_url' => ValidationRules::youtubeUrl(required: true),
                'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
                'is_visible' => ['required', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );
    }
}

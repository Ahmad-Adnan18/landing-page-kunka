<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Response;

/**
 * Generates dynamic XML sitemap for public pages and published posts.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $staticUrls = [
            ['loc' => route('home'), 'lastmod' => now()->toAtomString()],
            ['loc' => route('public.profil'), 'lastmod' => now()->toAtomString()],
            ['loc' => route('public.program'), 'lastmod' => now()->toAtomString()],
            ['loc' => route('public.psb'), 'lastmod' => now()->toAtomString()],
            ['loc' => route('public.donasi'), 'lastmod' => now()->toAtomString()],
            ['loc' => route('public.berita.index'), 'lastmod' => now()->toAtomString()],
            ['loc' => route('public.kontak'), 'lastmod' => now()->toAtomString()],
        ];

        $posts = Post::query()
            ->published()
            ->orderByDesc('published_at')
            ->get(['slug', 'updated_at', 'published_at'])
            ->map(fn (Post $post) => [
                'loc' => route('public.berita.show', $post->slug),
                'lastmod' => ($post->updated_at ?? $post->published_at ?? now())->toAtomString(),
            ])
            ->all();

        $urls = array_merge($staticUrls, $posts);

        $xml = view('sitemap', ['urls' => $urls])->render();

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}

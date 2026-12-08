<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_create_post_draft')]
#[Description('Mengusulkan pembuatan draf berita baru (selalu berstatus draft, belum tersimpan sebelum confirm_proposal).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeCreatePostDraftTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_create_post_draft';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Judul artikel berita, maksimal 150 karakter.')->required(),
            'category' => $schema->string()->enum(['umum', 'wali_santri', 'alumni'])->required(),
            'excerpt' => $schema->string()->description('Ringkasan singkat 1-2 kalimat, maksimal 400 karakter.'),
            'body_html' => $schema->string()->description('Isi berita dalam paragraf HTML bersih (<p>, <ul>, <li>, <strong>).')->required(),
            'cover_url' => $schema->string()->description('Opsional. URL /storage/... yang persis ada dari hasil list_media.'),
        ];
    }
}

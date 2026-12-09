<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_batch_post_drafts')]
#[Description('Mengusulkan pembuatan 1 sampai 20 draf berita sekaligus dalam satu persetujuan dengan pengecekan anti-duplikasi (selalu berstatus draft).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeBatchPostDraftsTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_batch_post_drafts';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'articles' => $schema->array()
                ->description('Daftar 1 sampai 20 artikel draf baru yang akan diimpor sekaligus.')
                ->items(
                    $schema->object([
                        'title' => $schema->string()->description('Judul artikel berita, maksimal 150 karakter.')->required(),
                        'category' => $schema->string()->enum(['umum', 'wali_santri', 'alumni'])->required(),
                        'excerpt' => $schema->string()->description('Opsional. Ringkasan 1-2 kalimat, maksimal 400 karakter.'),
                        'body_html' => $schema->string()->description('Isi berita dalam HTML bersih (<p>, <h2>, <ul>, <li>, <strong>, <img>).')->required(),
                        'cover_url' => $schema->string()->description('Opsional. URL /storage/... yang sudah ada di server atau hasil /mcp/kunka/upload-media.'),
                    ])
                )
                ->required(),
            'skip_duplicates' => $schema->boolean()->description('Opsional (default true). Lewati artikel yang judul atau slug-nya sudah ada di website.'),
        ];
    }
}

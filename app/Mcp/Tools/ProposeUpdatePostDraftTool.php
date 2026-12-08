<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_update_post_draft')]
#[Description('Mengusulkan revisi berita yang sudah ada berdasarkan post_id dari list_posts. Belum tersimpan sebelum confirm_proposal.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpdatePostDraftTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_update_post_draft';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->integer()->required(),
            'title' => $schema->string(),
            'category' => $schema->string()->enum(['umum', 'wali_santri', 'alumni']),
            'excerpt' => $schema->string(),
            'body_html' => $schema->string(),
            'cover_url' => $schema->string()->description('Opsional. URL /storage/... dari list_media.'),
        ];
    }
}

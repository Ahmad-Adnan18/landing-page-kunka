<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_upsert_video')]
#[Description('Mengusulkan penambahan atau pembaruan video YouTube kegiatan. Isi video_id untuk mengedit video yang ada.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpsertVideoTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_upsert_video';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'video_id' => $schema->integer(),
            'title' => $schema->string()->required(),
            'youtube_url' => $schema->string()->description('URL valid youtube.com atau youtu.be')->required(),
            'sort_order' => $schema->integer(),
            'is_visible' => $schema->boolean(),
        ];
    }
}

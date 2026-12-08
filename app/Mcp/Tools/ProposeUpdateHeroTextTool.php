<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_update_hero_text')]
#[Description('Mengusulkan perubahan judul utama, subjudul, tombol CTA, atau poin keunggulan di bagian Hero beranda (tidak mengubah kaligrafi Arab atau foto).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpdateHeroTextTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_update_hero_text';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string(),
            'subtitle' => $schema->string(),
            'cta_label' => $schema->string(),
            'highlights' => $schema->array()->items($schema->string()),
        ];
    }
}

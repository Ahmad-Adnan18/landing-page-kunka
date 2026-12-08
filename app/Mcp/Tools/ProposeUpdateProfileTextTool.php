<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_update_profile_text')]
#[Description('Mengusulkan perubahan teks Sejarah, Visi, Misi, atau Legalitas di halaman Profil Pondok (foto & pengasuh tetap dipertahankan).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpdateProfileTextTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_update_profile_text';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string(),
            'history' => $schema->string(),
            'vision' => $schema->string(),
            'missions' => $schema->array()->items($schema->string()),
            'legality' => $schema->string(),
        ];
    }
}

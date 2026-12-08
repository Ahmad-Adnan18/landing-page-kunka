<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_upsert_faq')]
#[Description('Mengusulkan penambahan atau pembaruan FAQ pendaftaran santri baru (PSB).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpsertFaqTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_upsert_faq';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'faq_id' => $schema->integer(),
            'question' => $schema->string()->required(),
            'answer' => $schema->string()->required(),
            'sort_order' => $schema->integer(),
        ];
    }
}

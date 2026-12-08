<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_upsert_program')]
#[Description('Mengusulkan penambahan atau pembaruan jenjang Program Pendidikan (isi program_id untuk edit).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpsertProgramTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_upsert_program';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'program_id' => $schema->integer(),
            'level' => $schema->string()->description('Jenjang pendidikan, misal SMP Islam Terpadu')->required(),
            'name' => $schema->string()->description('Nama/fokus program')->required(),
            'description' => $schema->string(),
            'daily_activities' => $schema->string(),
            'sort_order' => $schema->integer(),
            'is_active' => $schema->boolean(),
        ];
    }
}

<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_upsert_schedule')]
#[Description('Mengusulkan penambahan atau pembaruan jadwal harian santri (kosongkan atau isi 0 pada program_id untuk jadwal umum).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpsertScheduleTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_upsert_schedule';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'schedule_id' => $schema->integer(),
            'program_id' => $schema->integer()->description('Opsional ID program dari list_programs_and_schedules.'),
            'time_range' => $schema->string()->description('Contoh: 04.30 - 05.30')->required(),
            'activity' => $schema->string()->required(),
            'description' => $schema->string(),
            'sort_order' => $schema->integer(),
        ];
    }
}

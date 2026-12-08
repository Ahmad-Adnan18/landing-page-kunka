<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_programs_and_schedules')]
#[Description('Melihat daftar jenjang program pendidikan dan jadwal kegiatan harian santri.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListProgramsAndSchedulesTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'list_programs_and_schedules';
    }
}

<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_videos')]
#[Description('Melihat daftar video YouTube kegiatan pondok beserta ID, URL, urutan, dan status tampil.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListVideosTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'list_videos';
    }
}

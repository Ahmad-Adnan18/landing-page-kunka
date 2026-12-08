<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_media')]
#[Description('Melihat daftar file gambar yang sudah diunggah di server beserta URL /storage/... yang valid.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListMediaTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'list_media';
    }
}

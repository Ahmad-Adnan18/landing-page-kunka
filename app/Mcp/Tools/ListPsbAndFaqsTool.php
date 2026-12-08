<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_psb_and_faqs')]
#[Description('Melihat informasi periode PSB aktif dan daftar FAQ pendaftaran santri baru.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListPsbAndFaqsTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'list_psb_and_faqs';
    }
}

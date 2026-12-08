<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_hero_and_portal')]
#[Description('Membaca data teks Hero beranda, daftar kartu Slider Layanan Utama, dan teks halaman Profil Pondok saat ini.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class GetHeroAndPortalTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'get_hero_and_portal';
    }
}

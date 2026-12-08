<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('propose_update_portal_slides')]
#[Description('Mengusulkan pembaruan daftar kartu pada Slider Layanan Utama di beranda (1 sampai 8 kartu).')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeUpdatePortalSlidesTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'propose_update_portal_slides';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'slides' => $schema->array()
                ->min(1)
                ->max(8)
                ->items(
                    $schema->object([
                        'kicker' => $schema->string(),
                        'title' => $schema->string()->required(),
                        'description' => $schema->string(),
                        'cta' => $schema->string()->required(),
                        'href' => $schema->string()->description('Path internal (/psb, /program, /donasi, /berita, /profil, /kontak) atau https://...')->required(),
                        'theme' => $schema->string()->enum(['maroon', 'cream', 'emerald', 'gold'])->required(),
                    ])
                )
                ->required(),
        ];
    }
}

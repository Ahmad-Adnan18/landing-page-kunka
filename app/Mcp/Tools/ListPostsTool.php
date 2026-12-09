<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_posts')]
#[Description('Melihat daftar berita dan pengumuman terbaru beserta ID, judul, kategori, status, dan opsional isi HTML lengkap (body_html).')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListPostsTool extends BaseRegistryTool
{
    protected function registryToolName(): string
    {
        return 'list_posts';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->integer()
                ->description('Opsional. Ambil satu artikel spesifik beserta isi HTML lengkapnya (body_html).'),
            'include_body' => $schema->boolean()
                ->description('Opsional. Sertakan body_html untuk merapikan formatting artikel (maks. 5 artikel sekaligus).'),
            'status' => $schema->string()
                ->enum(['draft', 'published'])
                ->description('Filter opsional berdasarkan status berita.'),
            'search' => $schema->string()
                ->description('Kata kunci pencarian judul berita.'),
        ];
    }
}

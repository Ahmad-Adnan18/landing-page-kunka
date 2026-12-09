<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class DocxAndBatchMcpImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AdminPermissions::ensureExist();

        if (! file_exists(storage_path('oauth-private.key')) || ! file_exists(storage_path('oauth-public.key'))) {
            $this->artisan('passport:keys', ['--no-interaction' => true]);
        }
    }

    public function test_mcp_batch_post_drafts_creates_single_proposal_and_skips_duplicates(): void
    {
        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole(Role::findOrCreate('editor', 'web'));
        $editor->givePermissionTo(AdminPermissions::MANAGE_POSTS);

        Post::query()->create([
            'user_id' => $editor->id,
            'title' => 'Artikel Sudah Ada',
            'slug' => 'artikel-sudah-ada',
            'excerpt' => 'Ringkasan lama.',
            'body' => '<p>Konten lama.</p>',
            'category' => 'umum',
            'is_featured' => false,
            'status' => Post::STATUS_PUBLISHED,
        ]);

        Passport::actingAs($editor, ['mcp:use'], 'api');

        $proposeResponse = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'propose_batch_post_drafts',
                'arguments' => [
                    'articles' => [
                        [
                            'title' => 'Artikel Sudah Ada',
                            'category' => 'umum',
                            'body_html' => '<p>Seharusnya dilewati karena duplikat.</p>',
                        ],
                        [
                            'title' => 'Kajian Kitab Kuning Pekan Ini',
                            'category' => 'wali_santri',
                            'body_html' => '<p>Agenda kajian kitab kuning bersama pengasuh.</p>',
                        ],
                        [
                            'title' => 'Reuni Akbar Alumni Angkatan Pertama',
                            'category' => 'alumni',
                            'body_html' => '<p>Silaturahmi alumni akan digelar bulan depan.</p>',
                        ],
                    ],
                ],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $proposeResponse->assertOk();
        $this->assertFalse((bool) $proposeResponse->json('result.isError'));

        $payload = json_decode((string) $proposeResponse->json('result.content.0.text'), true);
        $this->assertSame('proposal_created', $payload['status'] ?? null);
        $proposalId = (string) ($payload['proposal_id'] ?? '');
        $this->assertNotEmpty($proposalId);

        // Database tetap hanya punya 1 post lama sebelum confirm_proposal.
        $this->assertDatabaseCount('posts', 1);

        $confirmResponse = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'confirm_proposal',
                'arguments' => ['proposal_id' => $proposalId],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $confirmResponse->assertOk();
        $this->assertFalse(
            (bool) $confirmResponse->json('result.isError'),
            (string) $confirmResponse->json('result.content.0.text'),
        );

        $this->assertDatabaseCount('posts', 3);
        $this->assertDatabaseHas('posts', [
            'title' => 'Kajian Kitab Kuning Pekan Ini',
            'category' => 'wali_santri',
            'status' => Post::STATUS_DRAFT,
        ]);
        $this->assertDatabaseHas('posts', [
            'title' => 'Reuni Akbar Alumni Angkatan Pertama',
            'category' => 'alumni',
            'status' => Post::STATUS_DRAFT,
        ]);
    }

    public function test_mcp_and_admin_import_docx_extract_text_and_embedded_images_safely(): void
    {
        Storage::fake('public');

        $editorPosts = User::factory()->create(['is_active' => true]);
        $editorPosts->assignRole(Role::findOrCreate('editor', 'web'));
        $editorPosts->givePermissionTo(AdminPermissions::MANAGE_POSTS);

        $editorVideosOnly = User::factory()->create(['is_active' => true]);
        $editorVideosOnly->assignRole(Role::findOrCreate('editor', 'web'));
        $editorVideosOnly->givePermissionTo(AdminPermissions::MANAGE_VIDEOS);

        $docxBytes = $this->makeSampleDocxBinary(
            title: 'Kegiatan Pramuka Santri Putra',
            paragraphs: [
                'Para santri mengikuti latihan kepramukaan di lapangan utama.',
                '<script>alert("xss")</script>Alhamdulillah kegiatan berjalan tertib dan lancar.',
            ],
            imageCount: 2,
        );

        $fileForMcp = UploadedFile::fake()->createWithContent('kegiatan-pramuka.docx', $docxBytes);

        // Editor tanpa izin berita diblokir.
        Passport::actingAs($editorVideosOnly, ['mcp:use'], 'api');
        $this->post('/mcp/kunka/import-docx', ['files' => [$fileForMcp]], ['Accept' => 'application/json'])
            ->assertForbidden();

        // Editor berita via MCP membuat proposal 2-tahap tanpa langsung menulis ke database.
        Passport::actingAs($editorPosts, ['mcp:use'], 'api');
        $importMcp = $this->post('/mcp/kunka/import-docx', [
            'files' => [UploadedFile::fake()->createWithContent('kegiatan-pramuka.docx', $docxBytes)],
            'category' => 'umum',
        ], ['Accept' => 'application/json']);

        $importMcp->assertOk()->assertJsonPath('status', 'proposal_created');
        $proposalId = (string) $importMcp->json('proposal_id');
        $this->assertSame(2, $importMcp->json('articles_preview.0.extracted_images_count'));
        $this->assertDatabaseCount('posts', 0);

        $confirmResponse = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 9,
            'method' => 'tools/call',
            'params' => [
                'name' => 'confirm_proposal',
                'arguments' => ['proposal_id' => $proposalId],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $confirmResponse->assertOk();
        $this->assertFalse(
            (bool) $confirmResponse->json('result.isError'),
            (string) $confirmResponse->json('result.content.0.text'),
        );

        $post = Post::query()->firstOrFail();
        $this->assertSame('Kegiatan Pramuka Santri Putra', $post->title);
        $this->assertSame(Post::STATUS_DRAFT, $post->status);
        $this->assertStringStartsWith('/storage/posts/', (string) $post->cover);
        $this->assertStringEndsWith('.webp', (string) $post->cover);
        $this->assertStringContainsString('/storage/news-inline/', $post->body);
        $this->assertStringNotContainsString('<script>', $post->body);

        // AI Agent via MCP dapat membaca body_html lengkap lewat list_posts(post_id=...) untuk merapikan formatting.
        $readPost = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'list_posts',
                'arguments' => ['post_id' => $post->id],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $readPost->assertOk();
        $readPayload = json_decode((string) $readPost->json('result.content.0.text'), true);
        $this->assertStringContainsString('/storage/news-inline/', (string) ($readPayload['posts'][0]['body_html'] ?? ''));

        // Upload langsung via panel admin UI juga melewati anti-duplikat saat judul sama diunggah ulang.
        $secondDocx = $this->makeSampleDocxBinary(
            title: 'Pembagian Rapor Semester Ganjil',
            paragraphs: ['Wali santri hadir mengambil rapor hasil belajar santri.'],
            imageCount: 1,
        );

        $this->actingAs($editorPosts)
            ->post(route('admin.posts.import-docx'), [
                'files' => [
                    UploadedFile::fake()->createWithContent('duplikat.docx', $docxBytes),
                    UploadedFile::fake()->createWithContent('rapor.docx', $secondDocx),
                ],
                'category' => 'wali_santri',
                'skip_duplicates' => true,
            ])
            ->assertRedirect(route('admin.posts.index', ['status' => Post::STATUS_DRAFT]));

        $this->assertDatabaseCount('posts', 2);
        $this->assertDatabaseHas('posts', [
            'title' => 'Pembagian Rapor Semester Ganjil',
            'category' => 'wali_santri',
            'status' => Post::STATUS_DRAFT,
        ]);
    }

    public function test_malicious_or_traversal_docx_archive_is_rejected_safely(): void
    {
        Storage::fake('public');

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole(Role::findOrCreate('editor', 'web'));
        $editor->givePermissionTo(AdminPermissions::MANAGE_POSTS);

        $tmpZip = tempnam(sys_get_temp_dir(), 'bad_docx_');
        $zip = new ZipArchive;
        $zip->open($tmpZip, ZipArchive::OVERWRITE);
        $zip->addFromString('../evil.txt', 'hacker');
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Test</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $badBytes = (string) file_get_contents($tmpZip);
        @unlink($tmpZip);

        Passport::actingAs($editor, ['mcp:use'], 'api');

        $this->post('/mcp/kunka/import-docx', [
            'files' => [UploadedFile::fake()->createWithContent('evil.docx', $badBytes)],
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertDatabaseCount('posts', 0);
    }

    /**
     * Build a minimal valid .docx archive in memory with headings, paragraphs, and PNG images.
     *
     * @param  list<string>  $paragraphs
     */
    private function makeSampleDocxBinary(string $title, array $paragraphs, int $imageCount = 1): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'sample_docx_');
        $zip = new ZipArchive;
        $zip->open($tmpFile, ZipArchive::OVERWRITE);

        $rels = [];
        $drawingXml = [];

        for ($i = 1; $i <= $imageCount; $i++) {
            $relId = "rId{$i}";
            $mediaName = "media/image{$i}.png";
            $rels[] = '<Relationship Id="'.$relId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="'.$mediaName.'"/>';

            $img = imagecreatetruecolor(80, 60);
            $color = imagecolorallocate($img, 155, 31, 35);
            imagefill($img, 0, 0, $color);
            ob_start();
            imagepng($img);
            $pngBytes = (string) ob_get_clean();
            imagedestroy($img);

            $zip->addFromString("word/{$mediaName}", $pngBytes);

            $drawingXml[] = '<w:p><w:r><w:drawing><a:blip xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" r:embed="'.$relId.'"/></w:drawing></w:r></w:p>';
        }

        $bodyParts = [
            '<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>'.htmlspecialchars($title, ENT_XML1).'</w:t></w:r></w:p>',
        ];

        foreach ($paragraphs as $index => $text) {
            $bodyParts[] = '<w:p><w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p>';
            if (isset($drawingXml[$index])) {
                $bodyParts[] = $drawingXml[$index];
            }
        }

        for ($j = count($paragraphs); $j < count($drawingXml); $j++) {
            $bodyParts[] = $drawingXml[$j];
        }

        $docXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<w:body>'.implode('', $bodyParts).'</w:body>'
            .'</w:document>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .implode('', $rels)
            .'</Relationships>';

        $zip->addFromString('word/document.xml', $docXml);
        $zip->addFromString('word/_rels/document.xml.rels', $relsXml);
        $zip->close();

        $bytes = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $bytes;
    }
}

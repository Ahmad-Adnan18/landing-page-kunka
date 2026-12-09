<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\ConfirmProposalTool;
use App\Mcp\Tools\GetHeroAndPortalTool;
use App\Mcp\Tools\ListMediaTool;
use App\Mcp\Tools\ListPostsTool;
use App\Mcp\Tools\ListProgramsAndSchedulesTool;
use App\Mcp\Tools\ListPsbAndFaqsTool;
use App\Mcp\Tools\ListVideosTool;
use App\Mcp\Tools\ProposeBatchPostDraftsTool;
use App\Mcp\Tools\ProposeCreatePostDraftTool;
use App\Mcp\Tools\ProposeUpdateHeroTextTool;
use App\Mcp\Tools\ProposeUpdatePortalSlidesTool;
use App\Mcp\Tools\ProposeUpdatePostDraftTool;
use App\Mcp\Tools\ProposeUpdateProfileTextTool;
use App\Mcp\Tools\ProposeUpsertFaqTool;
use App\Mcp\Tools\ProposeUpsertProgramTool;
use App\Mcp\Tools\ProposeUpsertScheduleTool;
use App\Mcp\Tools\ProposeUpsertVideoTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Kun Karima CMS MCP')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    Anda terhubung ke panel admin resmi Pondok Pesantren Kun Karima.
    Aturan wajib:
    1. Selalu panggil tool baca (get_hero_and_portal, list_posts, list_videos, list_programs_and_schedules, list_psb_and_faqs, list_media) terlebih dahulu sebelum mengusulkan perubahan agar ID dan isi terkini akurat.
    2. Seluruh tool propose_* TIDAK langsung mengubah database; tool tersebut hanya menyiapkan pratinjau berumur 15 menit dan mengembalikan proposal_id.
    3. Untuk mengunggah 2-20 artikel sekaligus, gunakan propose_batch_post_drafts (atau endpoint /mcp/kunka/import-docx untuk file .docx dengan foto tertanam) lalu konfirmasi dengan confirm_proposal.
    4. Setelah memanggil propose_*, SELALU tampilkan perbandingan Sebelum vs Sesudah kepada pengguna dan tanyakan konfirmasi. Baru panggil confirm_proposal(proposal_id) setelah pengguna menyetujui secara eksplisit.
    5. Jangan mengarang ID, slug, atau URL /storage/.... Untuk sampul berita gunakan URL dari list_media atau hasil ekstraksi /mcp/kunka/upload-media.
    6. Berita baru selalu disimpan sebagai Draf (draft). Hak akses user, target/WA donasi, biaya/syarat PSB, dan hapus data tidak tersedia melalui MCP.
MARKDOWN)]
class KunkaMcpServer extends Server
{
    protected array $tools = [
        GetHeroAndPortalTool::class,
        ListMediaTool::class,
        ListPostsTool::class,
        ListVideosTool::class,
        ListProgramsAndSchedulesTool::class,
        ListPsbAndFaqsTool::class,
        ProposeCreatePostDraftTool::class,
        ProposeBatchPostDraftsTool::class,
        ProposeUpdatePostDraftTool::class,
        ProposeUpsertVideoTool::class,
        ProposeUpsertProgramTool::class,
        ProposeUpsertScheduleTool::class,
        ProposeUpsertFaqTool::class,
        ProposeUpdateHeroTextTool::class,
        ProposeUpdatePortalSlidesTool::class,
        ProposeUpdateProfileTextTool::class,
        ConfirmProposalTool::class,
    ];
}

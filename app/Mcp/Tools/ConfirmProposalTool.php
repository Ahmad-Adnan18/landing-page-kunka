<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Services\Ai\AssistantOrchestrator;
use App\Services\Ai\AssistantToolRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

#[Name('confirm_proposal')]
#[Description('Menerapkan usulan perubahan yang sebelumnya dibuat oleh tool propose_* berdasarkan proposal_id setelah pengguna memberi persetujuan.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ConfirmProposalTool extends Tool
{
    public function shouldRegister(): bool
    {
        $user = $this->resolveAdmin();
        if (! $user) {
            return false;
        }

        return count(app(AssistantToolRegistry::class)->declarationsFor($user)) > 0;
    }

    public function handle(Request $request, AssistantOrchestrator $orchestrator): Response
    {
        $user = $this->resolveAdmin($request);
        if (! $user) {
            return Response::error('Autentikasi akun pengurus yang aktif dibutuhkan untuk mengonfirmasi usulan.');
        }

        $validated = $request->validate([
            'proposal_id' => ['required', 'uuid'],
        ]);

        try {
            $outcome = $orchestrator->applyProposal($user, (string) $validated['proposal_id'], 'mcp_ai');

            return Response::json([
                'ok' => true,
                'message' => $outcome['message'],
                'admin_path' => $outcome['redirect_url'],
            ]);
        } catch (HttpExceptionInterface $exception) {
            return Response::error($exception->getMessage() ?: 'Usulan perubahan tidak ditemukan atau tidak diizinkan.');
        }
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'proposal_id' => $schema->string()
                ->description('UUID proposal_id yang dikembalikan oleh tool propose_*')
                ->required(),
        ];
    }

    private function resolveAdmin(?Request $mcpRequest = null): ?User
    {
        $candidate = $mcpRequest?->user('api')
            ?? $mcpRequest?->user()
            ?? request()?->user('api')
            ?? request()?->user();

        if (! $candidate instanceof User || ! $candidate->is_active || ! $candidate->hasAnyRole(['superadmin', 'editor'])) {
            return null;
        }

        return $candidate;
    }
}

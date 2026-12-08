<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Services\Ai\AssistantOrchestrator;
use App\Services\Ai\AssistantToolRegistry;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Shared adapter bridging Laravel MCP tools to AssistantToolRegistry with strict RBAC and 2-step proposal staging.
 */
abstract class BaseRegistryTool extends Tool
{
    abstract protected function registryToolName(): string;

    public function shouldRegister(): bool
    {
        $user = $this->resolveAuthenticatedAdmin();
        if (! $user) {
            return false;
        }

        return app(AssistantToolRegistry::class)->canUseTool($user, $this->registryToolName());
    }

    public function handle(
        Request $request,
        AssistantToolRegistry $registry,
        AssistantOrchestrator $orchestrator,
    ): Response {
        $user = $this->resolveAuthenticatedAdmin($request);
        if (! $user) {
            return Response::error('Autentikasi akun pengurus yang aktif dibutuhkan untuk mengakses tool ini.');
        }

        $outcome = $registry->handleToolCall($user, $this->registryToolName(), $request->all());

        if ($outcome['kind'] === 'error') {
            return Response::error((string) ($outcome['output']['error'] ?? 'Permintaan tool tidak valid.'));
        }

        if ($outcome['kind'] === 'proposal' && isset($outcome['proposal'])) {
            $preview = $orchestrator->stageProposal($user, $outcome['proposal']);

            return Response::json([
                'status' => 'proposal_created',
                'proposal_id' => $preview['id'],
                'module' => $preview['module'],
                'action_label' => $preview['action_label'],
                'summary' => $preview['summary'],
                'before' => $preview['before'],
                'after' => $preview['after'],
                'warnings' => $preview['warnings'],
                'next_step' => 'BELUM TERSIMPAN ke database. Tampilkan ringkasan Sebelum vs Sesudah ini ke pengguna terlebih dahulu dan minta persetujuan. Baru panggil tool confirm_proposal dengan proposal_id ini setelah pengguna menyetujui.',
            ]);
        }

        return Response::json($outcome['output']);
    }

    protected function resolveAuthenticatedAdmin(?Request $mcpRequest = null): ?User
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

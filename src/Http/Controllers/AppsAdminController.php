<?php

namespace iEducar\Packages\BuritiAppsApi\Http\Controllers;

use App\Models\Notification;
use App\Models\NotificationType;
use App\User;
use iEducar\Packages\BuritiAppsApi\Services\AppsGovernancaService;
use iEducar\Packages\BuritiAppsApi\Services\AppsMonitorService;
use iEducar\Packages\BuritiAppsApi\Services\AppsUsuarioEscopoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AppsAdminController
{
    public function __construct(
        private readonly AppsGovernancaService $gov,
        private readonly AppsUsuarioEscopoService $escopo,
        private readonly AppsMonitorService $monitor,
    ) {}

    public function suspenderUsuario(Request $request, int $usuario): JsonResponse
    {
        $data = $request->validate([
            'motivo' => 'nullable|string|max:255',
        ]);

        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Perfil admin exigido', 'code' => 'forbidden'], 403);
        }

        $user = User::query()->find($usuario);
        if ($user === null) {
            return response()->json(['message' => 'Usuário não encontrado'], 404);
        }
        if (! $this->escopo->podeGerenciar($ator, $user)) {
            return response()->json(['message' => 'Fora do escopo', 'code' => 'fora_do_escopo'], 403);
        }

        $result = $this->gov->suspenderUsuario($user, $data['motivo'] ?? null);

        return response()->json(['ok' => true] + $result);
    }

    public function reativarUsuario(Request $request, int $usuario): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Perfil admin exigido', 'code' => 'forbidden'], 403);
        }

        $user = User::query()->find($usuario);
        if ($user === null) {
            return response()->json(['message' => 'Usuário não encontrado'], 404);
        }

        return response()->json(['ok' => true] + $this->gov->reativarUsuario($user));
    }

    public function bloquearMunicipio(Request $request): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Somente admin bloqueia o município', 'code' => 'forbidden'], 403);
        }

        $data = $request->validate([
            'mensagem' => 'nullable|string|max:500',
        ]);

        return response()->json(['ok' => true] + $this->gov->bloquearMunicipio($data['mensagem'] ?? null));
    }

    public function liberarMunicipio(Request $request): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Somente admin libera o município', 'code' => 'forbidden'], 403);
        }

        return response()->json(['ok' => true] + $this->gov->liberarMunicipio());
    }

    public function statusGovernanca(): JsonResponse
    {
        $resumo = $this->monitor->resumo();

        return response()->json([
            'apps_habilitados' => $this->gov->appsHabilitados(),
            'mensagem' => $this->gov->mensagemSuspensao(),
            'require_login' => (bool) config('apps-api.require_login', true),
            'resumo' => $resumo,
        ]);
    }

    /**
     * Quem usa o app + tokens + dispositivos — espelho da Governança web.
     */
    public function sessoes(Request $request): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Perfil admin exigido', 'code' => 'forbidden'], 403);
        }

        return response()->json([
            'resumo' => $this->monitor->resumo(),
            'pessoas' => $this->monitor->pessoasComApp(),
            'tokens' => $this->monitor->tokensAtivos(),
            'dispositivos' => $this->monitor->dispositivos(),
        ]);
    }

    public function revogarToken(Request $request, int $token): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Perfil admin exigido', 'code' => 'forbidden'], 403);
        }

        $ok = $this->gov->revogarToken($token);

        return response()->json([
            'ok' => $ok,
            'message' => $ok ? "Token #{$token} revogado" : 'Token não encontrado',
        ], $ok ? 200 : 404);
    }

    public function auditoria(Request $request): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Perfil admin exigido', 'code' => 'forbidden'], 403);
        }

        $limite = min(200, max(10, (int) $request->query('limite', 80)));

        return response()->json([
            'data' => $this->monitor->historicoBloqueios($limite),
        ]);
    }

    /** Simula notificação na caixa do painel do admin autenticado (produção). */
    public function simularNotificacao(Request $request): JsonResponse
    {
        /** @var User $ator */
        $ator = $request->user();
        if (! $this->exigeAdmin($ator)) {
            return response()->json(['message' => 'Perfil admin exigido', 'code' => 'forbidden'], 403);
        }

        $data = $request->validate([
            'texto' => 'nullable|string|max:500',
        ]);
        $texto = trim((string) ($data['texto'] ?? ''));
        if ($texto === '') {
            $texto = '[SGE-ECO] Simulação: fluxos do app (carrinho almox, inserts e módulos) disponíveis no Ecossistema 3.0.';
        }

        try {
            $n = Notification::query()->create([
                'text' => $texto,
                'link' => '/apps-api/governanca',
                'read_at' => null,
                'user_id' => (int) $ator->getKey(),
                'type_id' => NotificationType::OTHER,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'code' => 'notif_erro',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Notificação criada',
            'id' => (int) $n->getKey(),
            'texto' => $texto,
            'url_painel' => url('/notificacoes'),
        ], 201);
    }

    private function exigeAdmin(User $ator): bool
    {
        return method_exists($ator, 'isAdmin') && $ator->isAdmin();
    }
}

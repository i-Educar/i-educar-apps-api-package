<?php

namespace iEducar\Packages\BuritiAppsApi\Http\Controllers;

use iEducar\Packages\BuritiAppsApi\Services\EquipeOperacaoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppsEquipeController
{
    public function painel(EquipeOperacaoService $svc): JsonResponse
    {
        return response()->json([
            'escopo' => 'equipe',
            'painel' => $svc->painel(),
        ]);
    }

    public function almoxPedidos(EquipeOperacaoService $svc): JsonResponse
    {
        $data = $svc->almoxPedidos();

        return response()->json([
            'escopo' => 'equipe',
            'data' => $data,
            'meta' => ['total' => count($data)],
        ]);
    }

    public function almoxFormularioCarrinho(Request $request, EquipeOperacaoService $svc): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof \App\User) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxFormularioCarrinho($user);
        if (empty($out['ok'])) {
            return $this->jsonOperacao($out);
        }

        return response()->json([
            'escopo' => 'equipe',
            'data' => $out['data'],
        ]);
    }

    public function almoxAbrir(Request $request, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'escola' => 'required|string|max:180',
            'setor' => 'required|string|max:120',
            'solicitante_id' => 'nullable|integer|min:1',
        ]);
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxAbrirCarrinho(
            (int) $userId,
            (string) $data['escola'],
            (string) $data['setor'],
            isset($data['solicitante_id']) ? (int) $data['solicitante_id'] : 0,
        );

        return $this->jsonOperacao($out, 201);
    }

    public function almoxAdicionarItem(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'modo' => 'nullable|string|in:catalogo,fora_catalogo',
            'titulo' => 'nullable|string|max:180',
            'item' => 'nullable|string|max:180',
            'quantidade' => 'nullable|integer|min:1|max:9999',
            'sku' => 'nullable|string|max:64',
        ]);
        $item = trim((string) ($data['item'] ?? $data['sku'] ?? $data['titulo'] ?? ''));
        if ($item === '' && trim((string) ($data['titulo'] ?? '')) === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Selecione um item do catálogo.',
                'code' => 'validacao',
            ], 422);
        }
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $modo = (string) ($data['modo'] ?? 'catalogo');
        $sku = isset($data['sku'])
            ? (string) $data['sku']
            : ($modo === 'catalogo' ? $item : null);
        $out = $svc->almoxAdicionarItem(
            $id,
            (int) $userId,
            (string) ($data['titulo'] ?? $item),
            isset($data['quantidade']) ? (int) $data['quantidade'] : 1,
            $sku,
            $modo,
        );

        return $this->jsonOperacao($out);
    }

    public function almoxPedido(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $pedido = $svc->almoxPedido($id, $request->user());
        if ($pedido === null) {
            return response()->json(['message' => 'Pedido não encontrado', 'code' => 'not_found'], 404);
        }

        return response()->json(['escopo' => 'equipe', 'data' => $pedido]);
    }

    public function almoxQr(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $userId = $request->user()?->getKey();

        return $this->jsonOperacao($svc->almoxQr($id, $userId ? (int) $userId : null));
    }

    public function almoxEtiquetas(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $userId = $request->user()?->getKey();

        return $this->jsonOperacao($svc->almoxEtiquetas($id, $userId ? (int) $userId : null));
    }

    public function almoxConfirmar(Request $request, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|string|min:8|max:120',
        ]);
        $userId = $request->user()?->getKey();
        $out = $svc->almoxConfirmarPorToken($data['token'], $userId ? (int) $userId : null);
        if (! $out['ok']) {
            $code = (string) ($out['code'] ?? 'almox_confirm_erro');
            $status = match ($code) {
                'nao_autenticado' => 401,
                'sem_permissao_entrega', 'sem_permissao_etapa' => 403,
                default => 422,
            };

            return response()->json($out + ['code' => $code], $status);
        }

        return response()->json(['escopo' => 'equipe'] + $out);
    }

    public function almoxAssinar(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'etapa' => 'required|string|in:aceite,entrega,conferencia',
            'observacao' => 'nullable|string|max:2000',
        ]);
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxAssinarEtapa(
            $id,
            (string) $data['etapa'],
            (int) $userId,
            isset($data['observacao']) ? (string) $data['observacao'] : null,
        );
        if (! $out['ok']) {
            $code = (string) ($out['code'] ?? 'almox_assinar_erro');
            $status = match ($code) {
                'nao_autenticado' => 401,
                'sem_permissao_etapa' => 403,
                default => 422,
            };

            return response()->json($out + ['code' => $code], $status);
        }

        return response()->json(['escopo' => 'equipe'] + $out);
    }

    public function almoxSaldos(EquipeOperacaoService $svc): JsonResponse
    {
        $data = $svc->almoxSaldos();

        return response()->json([
            'escopo' => 'equipe',
            'data' => $data,
            'meta' => ['total' => count($data)],
        ]);
    }

    public function bibliotecaAcervo(EquipeOperacaoService $svc): JsonResponse
    {
        $data = $svc->bibliotecaAcervo();

        return response()->json([
            'escopo' => 'equipe',
            'data' => $data,
            'meta' => ['total' => count($data)],
        ]);
    }

    public function bibliotecaEmprestimos(EquipeOperacaoService $svc): JsonResponse
    {
        $data = $svc->bibliotecaEmprestimos();

        return response()->json([
            'escopo' => 'equipe',
            'data' => $data,
            'meta' => ['total' => count($data)],
        ]);
    }

    public function almoxFechar(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxFechar($id, (int) $userId);

        return $this->jsonOperacao($out);
    }

    public function almoxMarcarSeparado(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxMarcarSeparado($id, (int) $userId);

        return $this->jsonOperacao($out);
    }

    public function almoxMarcarEmTransito(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxMarcarEmTransito($id, (int) $userId);

        return $this->jsonOperacao($out);
    }

    public function bibliotecaEmprestar(Request $request, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'obra_id' => 'required|integer|min:1',
            'leitor' => 'required|string|max:180',
            'dias' => 'nullable|integer|min:1|max:60',
        ]);
        $out = $svc->bibliotecaEmprestar(
            (int) $data['obra_id'],
            (string) $data['leitor'],
            isset($data['dias']) ? (int) $data['dias'] : 7,
        );

        return $this->jsonOperacao($out, 201);
    }

    public function bibliotecaDevolver(int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $out = $svc->bibliotecaDevolver($id);

        return $this->jsonOperacao($out);
    }

    public function contratacoesProcessos(EquipeOperacaoService $svc): JsonResponse
    {
        $data = $svc->contratacoesProcessos();

        return response()->json([
            'escopo' => 'equipe',
            'data' => $data,
            'meta' => ['total' => count($data)],
        ]);
    }

    /**
     * @param  array{ok:bool,message?:string,code?:string}  $out
     */
    private function jsonOperacao(array $out, int $okStatus = 200): JsonResponse
    {
        if (empty($out['ok'])) {
            $code = (string) ($out['code'] ?? 'operacao_erro');
            $status = match ($code) {
                'nao_autenticado' => 401,
                'sem_permissao_etapa', 'sem_permissao_entrega' => 403,
                'modulo_ausente', 'not_found' => 404,
                default => 422,
            };

            return response()->json($out + ['code' => $code], $status);
        }

        return response()->json(['escopo' => 'equipe'] + $out, $okStatus);
    }
}

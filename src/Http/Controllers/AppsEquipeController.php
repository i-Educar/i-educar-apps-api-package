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

    public function almoxAbrir(Request $request, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'escola' => 'required|string|min:2|max:180',
            'setor' => 'nullable|string|max:120',
            'solicitante' => 'nullable|string|max:180',
        ]);
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxAbrirCarrinho(
            (int) $userId,
            (string) $data['escola'],
            isset($data['setor']) ? (string) $data['setor'] : null,
            isset($data['solicitante']) ? (string) $data['solicitante'] : null,
        );

        return $this->jsonOperacao($out, 201);
    }

    public function almoxAdicionarItem(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'titulo' => 'required|string|min:1|max:180',
            'quantidade' => 'nullable|integer|min:1|max:9999',
            'sku' => 'nullable|string|max:64',
        ]);
        $userId = $request->user()?->getKey();
        if (! $userId) {
            return response()->json(['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'], 401);
        }
        $out = $svc->almoxAdicionarItem(
            $id,
            (int) $userId,
            (string) $data['titulo'],
            isset($data['quantidade']) ? (int) $data['quantidade'] : 1,
            isset($data['sku']) ? (string) $data['sku'] : null,
        );

        return $this->jsonOperacao($out);
    }

    public function almoxPedido(int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $pedido = $svc->almoxPedido($id);
        if ($pedido === null) {
            return response()->json(['message' => 'Pedido não encontrado', 'code' => 'not_found'], 404);
        }

        return response()->json(['escopo' => 'equipe', 'data' => $pedido]);
    }

    public function almoxQr(int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $out = $svc->almoxQr($id);
        if (empty($out['ok'])) {
            return response()->json($out + ['code' => 'almox_qr_erro'], 422);
        }

        return response()->json(['escopo' => 'equipe'] + $out);
    }

    public function almoxEtiquetas(int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $out = $svc->almoxEtiquetas($id);
        if (empty($out['ok'])) {
            return response()->json($out + ['code' => 'almox_etiquetas_erro'], 404);
        }

        return response()->json(['escopo' => 'equipe'] + $out);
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
                'sem_permissao_entrega' => 403,
                default => 422,
            };

            return response()->json($out + ['code' => $code], $status);
        }

        return response()->json(['escopo' => 'equipe'] + $out);
    }

    public function almoxAssinar(Request $request, int $id, EquipeOperacaoService $svc): JsonResponse
    {
        $data = $request->validate([
            'etapa' => 'required|string|in:separacao,aceite,entrega,conferencia',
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

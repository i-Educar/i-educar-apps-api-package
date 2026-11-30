<?php

namespace iEducar\Packages\BuritiAppsApi\Http\Controllers;

use iEducar\Packages\BuritiAppsApi\Services\ConsultasModuloApp;
use iEducar\Packages\BuritiAppsApi\Services\FamiliaConsultaService;
use iEducar\Packages\BuritiAppsApi\Services\MobileExtrasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppsFamiliaController
{
    public function cardapio(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        $data = (string) $request->query('data', date('Y-m-d'));

        return response()->json(['escopo' => 'familia'] + $consultas->cardapio($request->user(), $data));
    }

    public function transporte(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'familia'] + $consultas->transporte($request->user()));
    }

    public function fila(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'familia'] + $consultas->fila($request->user()));
    }

    public function filhos(Request $request, FamiliaConsultaService $svc): JsonResponse
    {
        $data = $svc->filhos($request->user());

        return response()->json([
            'data' => $data,
            'meta' => [
                'fonte' => 'pmieducar.aluno + cadastro.fisica (responsável/mãe/pai)',
                'total' => count($data),
            ],
        ]);
    }

    public function frequencia(Request $request, int $aluno, FamiliaConsultaService $svc): JsonResponse
    {
        $result = $svc->frequencia($request->user(), $aluno);
        $status = (int) ($result['meta']['status'] ?? 200);

        return response()->json($result, $status === 403 ? 403 : 200);
    }

    public function notas(Request $request, int $aluno, FamiliaConsultaService $svc): JsonResponse
    {
        $result = $svc->notas($request->user(), $aluno);
        $status = (int) ($result['meta']['status'] ?? 200);

        return response()->json($result, $status === 403 ? 403 : 200);
    }

    public function uniforme(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'familia'] + $consultas->uniforme($request->user()));
    }

    public function atendimentos(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'familia'] + $consultas->atendimentos($request->user()));
    }

    public function biblioteca(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'familia'] + $consultas->bibliotecaFamilia($request->user()));
    }

    public function reunioes(Request $request, MobileExtrasService $extras): JsonResponse
    {
        return response()->json($extras->reunioes($request->user()));
    }

    public function confirmarReuniao(Request $request, int $id, MobileExtrasService $extras): JsonResponse
    {
        $data = $request->validate([
            'status' => 'nullable|string|in:confirmado,recusado,talvez',
        ]);
        $result = $extras->confirmarReuniao(
            $request->user(),
            $id,
            (string) ($data['status'] ?? 'confirmado'),
        );

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function faltasExcesso(Request $request, int $aluno, MobileExtrasService $extras): JsonResponse
    {
        $limite = (int) $request->query('limite', 15);
        $result = $extras->faltasExcesso($request->user(), $aluno, max(1, $limite));
        $status = (int) ($result['meta']['status'] ?? 200);

        return response()->json($result, $status === 403 ? 403 : 200);
    }
}

<?php

namespace iEducar\Packages\BuritiAppsApi\Http\Controllers;

use iEducar\Packages\BuritiAppsApi\Services\ConsultasModuloApp;
use iEducar\Packages\BuritiAppsApi\Services\DiarioProfessorApp;
use iEducar\Packages\BuritiAppsApi\Services\MobileExtrasService;
use iEducar\Packages\BuritiAppsApi\Services\ProfessorConsultaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppsProfessorController
{
    public function turmas(Request $request, ProfessorConsultaService $svc): JsonResponse
    {
        $ano = $request->query('ano');
        $data = $svc->turmas($request->user(), $ano !== null ? (int) $ano : null);

        return response()->json([
            'data' => $data,
            'meta' => [
                'fonte' => 'modules.professor_turma',
                'total' => count($data),
            ],
        ]);
    }

    public function historico(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json($consultas->lotacao($request->user()));
    }

    public function sync(Request $request, ProfessorConsultaService $svc): JsonResponse
    {
        $eventos = $request->input('eventos', []);
        if (! is_array($eventos)) {
            return response()->json(['message' => 'eventos deve ser array'], 422);
        }

        $result = $svc->sync($eventos, (int) $request->user()->id);

        return response()->json($result + [
            'ok' => (int) ($result['rejeitados'] ?? 0) === 0,
            'message' => ((int) ($result['efetivados'] ?? 0)) > 0
                ? 'Lançamentos efetivados no diário.'
                : (((int) ($result['pendentes'] ?? 0)) > 0
                    ? 'Lançamentos na fila. Serão efetivados quando o diário responder.'
                    : 'Nada novo para efetivar.'),
            'idempotencia' => 'uuid por evento (DB apps_api ou cache 7d)',
        ]);
    }

    public function diario(Request $request, ProfessorConsultaService $svc, DiarioProfessorApp $diario): JsonResponse
    {
        $turmaId = (int) $request->query('turma_id');
        $recusa = $this->recusarTurma($request, $svc, $turmaId);
        if ($recusa !== null) {
            return $recusa;
        }

        $out = $diario->consultar(
            (int) $request->user()->id,
            $turmaId,
            $request->query('componente_id'),
            $request->query('etapa'),
        );

        return response()->json($out, ($out['ok'] ?? false) ? 200 : 422);
    }

    public function diarioAvaliacao(Request $request, ProfessorConsultaService $svc, DiarioProfessorApp $diario): JsonResponse
    {
        $data = $request->validate([
            'turma_id' => 'required|integer',
            'componente_id' => 'required',
            'etapa' => 'required',
            'data' => 'required|date_format:Y-m-d',
            'descricao' => 'nullable|string|max:255',
            'pontos' => 'nullable|numeric|min:0',
            'instrumento_id' => 'nullable|integer',
        ]);

        return $this->gravarDiario($request, $svc, $diario, 'avaliacoes', $data);
    }

    public function diarioNotas(Request $request, ProfessorConsultaService $svc, DiarioProfessorApp $diario): JsonResponse
    {
        $data = $request->validate([
            'turma_id' => 'required|integer',
            'componente_id' => 'required',
            'etapa' => 'required',
            'avaliacao_id' => 'required|integer',
            'lancamentos' => 'required|array|min:1',
            'lancamentos.*.aluno_id' => 'required',
            'lancamentos.*.nota' => 'required|numeric',
        ]);

        return $this->gravarDiario($request, $svc, $diario, 'notas', $data);
    }

    public function diarioConteudo(Request $request, ProfessorConsultaService $svc, DiarioProfessorApp $diario): JsonResponse
    {
        $data = $request->validate([
            'turma_id' => 'required|integer',
            'componente_id' => 'required',
            'etapa' => 'required',
            'data' => 'required|date_format:Y-m-d',
            'conteudo' => 'required|string|max:2000',
            'atividades' => 'nullable|string|max:5000',
        ]);

        return $this->gravarDiario($request, $svc, $diario, 'conteudos', $data);
    }

    public function diarioParecer(Request $request, ProfessorConsultaService $svc, DiarioProfessorApp $diario): JsonResponse
    {
        $data = $request->validate([
            'turma_id' => 'required|integer',
            'componente_id' => 'required',
            'etapa' => 'required',
            'lancamentos' => 'required|array|min:1',
            'lancamentos.*.aluno_id' => 'required',
            'lancamentos.*.texto' => 'nullable|string|max:5000',
        ]);

        return $this->gravarDiario($request, $svc, $diario, 'pareceres', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function gravarDiario(Request $request, ProfessorConsultaService $svc, DiarioProfessorApp $diario, string $acao, array $data): JsonResponse
    {
        $recusa = $this->recusarTurma($request, $svc, (int) $data['turma_id']);
        if ($recusa !== null) {
            return $recusa;
        }

        $out = $diario->gravar($acao, (int) $request->user()->id, $data);

        return response()->json($out, ($out['ok'] ?? false) ? 200 : 422);
    }

    private function recusarTurma(Request $request, ProfessorConsultaService $svc, int $turmaId): ?JsonResponse
    {
        if ($turmaId < 1 || ! $svc->servidorTemTurma((int) $request->user()->id, $turmaId)) {
            return response()->json([
                'ok' => false,
                'message' => 'Turma fora do escopo do professor',
                'code' => 'turma_fora_do_escopo',
            ], 403);
        }

        return null;
    }

    public function chamada(Request $request, ProfessorConsultaService $svc): JsonResponse
    {
        $payload = $request->validate([
            'uuid' => 'required|string|max:64',
            'turma_id' => 'required|integer',
            'data' => 'required|date_format:Y-m-d',
            'lancamentos' => 'required|array|min:1',
            'lancamentos.*.aluno_id' => 'required|integer',
            'lancamentos.*.presente' => 'required|boolean',
        ]);

        $result = $svc->sync([[
            'uuid' => $payload['uuid'],
            'tipo' => 'chamada',
            'payload' => $payload,
        ]], (int) $request->user()->id);

        return $this->respostaLancamento($result, 'Chamada efetivada no diário.');
    }

    public function notas(Request $request, ProfessorConsultaService $svc): JsonResponse
    {
        $payload = $request->validate([
            'uuid' => 'required|string|max:64',
            'turma_id' => 'required|integer',
            'componente_id' => 'required|integer',
            'etapa' => 'required|string|max:8',
            'lancamentos' => 'required|array|min:1',
            'lancamentos.*.aluno_id' => 'required|integer',
            'lancamentos.*.nota' => 'required|numeric',
        ]);

        $result = $svc->sync([[
            'uuid' => $payload['uuid'],
            'tipo' => 'notas',
            'payload' => $payload,
        ]], (int) $request->user()->id);

        return $this->respostaLancamento($result, 'Nota efetivada no diário.');
    }

    public function horario(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'professor'] + $consultas->horario($request->user()));
    }

    public function eventos(Request $request, ConsultasModuloApp $consultas): JsonResponse
    {
        return response()->json(['escopo' => 'professor'] + $consultas->eventos());
    }

    public function conteudos(Request $request, MobileExtrasService $extras): JsonResponse
    {
        $turma = $request->query('turma_id');

        return response()->json($extras->listarConteudos(
            $request->user(),
            $turma !== null ? (int) $turma : null
        ));
    }

    public function criarConteudo(Request $request, MobileExtrasService $extras): JsonResponse
    {
        $payload = $request->validate([
            'uuid' => 'required|string|max:64',
            'turma_id' => 'required|integer',
            'titulo' => 'required|string|max:255',
            'tipo' => 'nullable|string|max:32',
            'data' => 'nullable|date_format:Y-m-d',
            'descricao' => 'nullable|string|max:5000',
        ]);

        $result = $extras->criarConteudo($request->user(), $payload);
        if (($result['code'] ?? '') === 'turma_fora_do_escopo') {
            return response()->json($result, 403);
        }

        return response()->json($result, ($result['ok'] ?? false) ? 201 : 422);
    }

    public function atualizarConteudo(Request $request, int $id, MobileExtrasService $extras): JsonResponse
    {
        $payload = $request->validate([
            'turma_id' => 'nullable|integer',
            'titulo' => 'nullable|string|max:255',
            'tipo' => 'nullable|string|max:32',
            'data' => 'nullable|date_format:Y-m-d',
            'descricao' => 'nullable|string|max:5000',
        ]);

        $result = $extras->atualizarConteudo($request->user(), $id, $payload);
        $status = match ($result['code'] ?? '') {
            'not_found' => 404,
            'turma_fora_do_escopo' => 403,
            default => ($result['ok'] ?? false) ? 200 : 422,
        };

        return response()->json($result, $status);
    }

    public function excluirConteudo(int $id, Request $request, MobileExtrasService $extras): JsonResponse
    {
        $result = $extras->excluirConteudo($request->user(), $id);
        $status = ($result['code'] ?? '') === 'not_found' ? 404 : (($result['ok'] ?? false) ? 200 : 422);

        return response()->json($result, $status);
    }

    /**
     * @param  array{itens?:list<array<string,mixed>>,efetivados?:int,pendentes?:int,duplicados?:int,rejeitados?:int}  $result
     */
    private function respostaLancamento(array $result, string $fallback): JsonResponse
    {
        if ($this->syncForaDoEscopo($result)) {
            return response()->json([
                'ok' => false,
                'message' => 'Turma fora do escopo do professor',
                'code' => 'turma_fora_do_escopo',
                'sync' => $result,
            ], 403);
        }

        $item = $result['itens'][0] ?? [];
        $message = (string) ($item['message'] ?? $fallback);
        $efetivado = (int) ($result['efetivados'] ?? 0) > 0;
        $pendente = (int) ($result['pendentes'] ?? 0) > 0;
        $duplicado = (int) ($result['duplicados'] ?? 0) > 0;
        $status = $efetivado || $duplicado ? 200 : ($pendente ? 202 : 422);

        return response()->json([
            'ok' => $efetivado || $duplicado,
            'efetivado' => $efetivado,
            'pendente' => $pendente && ! $efetivado,
            'message' => $message,
            'sync' => $result,
        ], $status);
    }

    /** @param array{itens?:list<array<string,mixed>>} $result */
    private function syncForaDoEscopo(array $result): bool
    {
        foreach ($result['itens'] ?? [] as $item) {
            if (($item['motivo'] ?? '') === 'turma_fora_do_escopo') {
                return true;
            }
        }

        return false;
    }
}

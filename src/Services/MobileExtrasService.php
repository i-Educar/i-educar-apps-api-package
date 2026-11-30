<?php

namespace iEducar\Packages\BuritiAppsApi\Services;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reuniões, excesso de faltas e conteúdos — fatia mobile.
 */
final class MobileExtrasService
{
    public function __construct(
        private readonly FamiliaConsultaService $familia,
        private readonly ProfessorConsultaService $professor,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function reunioes(User $user): array
    {
        try {
            if (Schema::hasTable('apps_api_reunioes')) {
                $rows = DB::table('apps_api_reunioes')
                    ->where('ativo', true)
                    ->whereDate('data', '>=', now()->subDays(7)->toDateString())
                    ->orderBy('data')
                    ->limit(50)
                    ->get();

                if ($rows->isNotEmpty()) {
                    return [
                        'data' => $rows->map(static fn ($r): array => [
                            'id' => $r->id,
                            'titulo' => $r->titulo,
                            'data' => $r->data,
                            'hora' => $r->hora,
                            'local' => $r->local,
                            'descricao' => $r->descricao,
                            'escola_id' => $r->escola_id,
                        ])->values()->all(),
                        'meta' => ['fonte' => 'apps_api_reunioes'],
                    ];
                }
            }
        } catch (Throwable) {
            // fallback abaixo
        }

        $filhos = $this->familia->filhos($user);
        $escola = $filhos[0]['matricula_atual']['escola_id'] ?? null;

        return [
            'data' => [
                [
                    'id' => 0,
                    'titulo' => 'Reunião de pais — acompanhamento pedagógico',
                    'data' => now()->addDays(7)->toDateString(),
                    'hora' => '19:00',
                    'local' => $escola ? "Escola #{$escola}" : 'Escola da rede',
                    'descricao' => 'Convocação geral. Comparecimento recomendado.',
                    'escola_id' => $escola,
                ],
            ],
            'meta' => [
                'fonte' => 'contrato-demo',
                'aviso' => 'Cadastre reuniões em apps_api_reunioes para substituir o demo',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function faltasExcesso(User $user, int $alunoId, int $limite = 15): array
    {
        $freq = $this->familia->frequencia($user, $alunoId);
        if (($freq['meta']['status'] ?? 200) === 403) {
            return $freq + ['excesso' => false, 'total_faltas' => 0, 'limite' => $limite];
        }

        $total = 0;
        foreach (($freq['data'] ?? []) as $item) {
            $total += (int) ($item['quantidade'] ?? 0);
        }

        $excesso = $total >= $limite;

        return [
            'data' => $freq['data'] ?? [],
            'excesso' => $excesso,
            'total_faltas' => $total,
            'limite' => $limite,
            'mensagem' => $excesso
                ? "Atenção: {$total} faltas registradas (limite {$limite})."
                : "Faltas acumuladas: {$total} (limite {$limite}).",
            'meta' => ($freq['meta'] ?? []) + ['regra' => 'soma quantidade falta_geral ≥ limite'],
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listarConteudos(User $user, ?int $turmaId = null): array
    {
        if (! Schema::hasTable('apps_api_conteudos')) {
            return [
                'data' => [],
                'meta' => ['aviso' => 'tabela apps_api_conteudos ausente'],
            ];
        }

        $q = DB::table('apps_api_conteudos')
            ->where('user_id', (int) $user->id)
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->limit(100);

        if ($turmaId !== null) {
            $q->where('turma_id', $turmaId);
        }

        $rows = $q->get();

        return [
            'data' => $rows->map(static fn ($r): array => [
                'id' => $r->id,
                'uuid' => $r->uuid,
                'turma_id' => $r->turma_id,
                'titulo' => $r->titulo,
                'tipo' => $r->tipo,
                'data' => $r->data,
                'descricao' => $r->descricao,
            ])->values()->all(),
            'meta' => ['fonte' => 'apps_api_conteudos', 'total' => $rows->count()],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function criarConteudo(User $user, array $payload): array
    {
        if (! Schema::hasTable('apps_api_conteudos')) {
            return [
                'ok' => false,
                'persisted' => false,
                'aviso' => 'tabela apps_api_conteudos ausente',
                'echo' => $payload,
            ];
        }

        $turmaId = (int) ($payload['turma_id'] ?? 0);
        if ($turmaId < 1) {
            return ['ok' => false, 'persisted' => false, 'code' => 'turma_obrigatoria', 'message' => 'turma_id obrigatório'];
        }
        if ($this->exigeEscopoTurma((int) $user->id)
            && ! $this->professor->servidorTemTurma((int) $user->id, $turmaId)) {
            return [
                'ok' => false,
                'persisted' => false,
                'code' => 'turma_fora_do_escopo',
                'message' => 'Turma fora do escopo do servidor',
            ];
        }

        $id = DB::table('apps_api_conteudos')->insertGetId([
            'uuid' => $payload['uuid'],
            'user_id' => (int) $user->id,
            'turma_id' => $turmaId,
            'titulo' => $payload['titulo'],
            'tipo' => $payload['tipo'] ?? 'atividade',
            'data' => $payload['data'] ?? now()->toDateString(),
            'descricao' => $payload['descricao'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'ok' => true,
            'persisted' => true,
            'id' => $id,
            'uuid' => $payload['uuid'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function atualizarConteudo(User $user, int $id, array $payload): array
    {
        if (! Schema::hasTable('apps_api_conteudos')) {
            return ['ok' => false, 'code' => 'tabela_ausente', 'message' => 'tabela apps_api_conteudos ausente'];
        }

        $row = DB::table('apps_api_conteudos')
            ->where('id', $id)
            ->where('user_id', (int) $user->id)
            ->first();
        if ($row === null) {
            return ['ok' => false, 'code' => 'not_found', 'message' => 'Conteúdo não encontrado'];
        }

        $turmaId = isset($payload['turma_id']) ? (int) $payload['turma_id'] : (int) $row->turma_id;
        if ($turmaId > 0
            && $this->exigeEscopoTurma((int) $user->id)
            && ! $this->professor->servidorTemTurma((int) $user->id, $turmaId)) {
            return ['ok' => false, 'code' => 'turma_fora_do_escopo', 'message' => 'Turma fora do escopo do servidor'];
        }

        $update = ['updated_at' => now()];
        foreach (['titulo', 'tipo', 'data', 'descricao'] as $campo) {
            if (array_key_exists($campo, $payload)) {
                $update[$campo] = $payload[$campo];
            }
        }
        if (isset($payload['turma_id'])) {
            $update['turma_id'] = $turmaId;
        }

        DB::table('apps_api_conteudos')->where('id', $id)->update($update);

        return ['ok' => true, 'id' => $id, 'message' => 'Conteúdo atualizado'];
    }

    /** @return array<string, mixed> */
    public function excluirConteudo(User $user, int $id): array
    {
        if (! Schema::hasTable('apps_api_conteudos')) {
            return ['ok' => false, 'code' => 'tabela_ausente', 'message' => 'tabela apps_api_conteudos ausente'];
        }

        $deleted = DB::table('apps_api_conteudos')
            ->where('id', $id)
            ->where('user_id', (int) $user->id)
            ->delete();

        if ($deleted < 1) {
            return ['ok' => false, 'code' => 'not_found', 'message' => 'Conteúdo não encontrado'];
        }

        return ['ok' => true, 'id' => $id, 'message' => 'Conteúdo excluído'];
    }

    /**
     * Confirma presença em reunião (RSVP).
     *
     * @return array<string, mixed>
     */
    public function confirmarReuniao(User $user, int $reuniaoId, string $status = 'confirmado'): array
    {
        $status = in_array($status, ['confirmado', 'recusado', 'talvez'], true) ? $status : 'confirmado';

        if ($reuniaoId < 1) {
            return ['ok' => false, 'code' => 'validacao', 'message' => 'reuniao_id inválido'];
        }

        if (! Schema::hasTable('apps_api_reuniao_rsvp')) {
            return [
                'ok' => true,
                'persisted' => false,
                'message' => 'RSVP aceito (tabela ausente — execute a migration)',
                'reuniao_id' => $reuniaoId,
                'status' => $status,
            ];
        }

        $now = now();
        $exists = DB::table('apps_api_reuniao_rsvp')
            ->where('reuniao_id', $reuniaoId)
            ->where('user_id', (int) $user->id)
            ->first();

        if ($exists) {
            DB::table('apps_api_reuniao_rsvp')->where('id', $exists->id)->update([
                'status' => $status,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('apps_api_reuniao_rsvp')->insert([
                'reuniao_id' => $reuniaoId,
                'user_id' => (int) $user->id,
                'status' => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return [
            'ok' => true,
            'persisted' => true,
            'reuniao_id' => $reuniaoId,
            'status' => $status,
            'message' => 'Presença registrada',
        ];
    }

    /** Em produção com vínculo professor_turma: só permite turmas do servidor. */
    private function exigeEscopoTurma(int $servidorId): bool
    {
        try {
            if (! Schema::hasTable('modules.professor_turma')) {
                return false;
            }

            return DB::table('modules.professor_turma')->where('servidor_id', $servidorId)->exists();
        } catch (Throwable) {
            return false;
        }
    }
}

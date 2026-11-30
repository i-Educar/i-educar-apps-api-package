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

        $id = DB::table('apps_api_conteudos')->insertGetId([
            'uuid' => $payload['uuid'],
            'user_id' => (int) $user->id,
            'turma_id' => (int) $payload['turma_id'],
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
}

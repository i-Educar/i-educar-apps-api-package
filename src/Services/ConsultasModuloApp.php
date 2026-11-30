<?php

namespace iEducar\Packages\BuritiAppsApi\Services;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Lê os módulos que o app só resumia, com o mesmo registro da web e só o que
 * pertence aos filhos ou à lotação de quem está logado.
 */
final class ConsultasModuloApp
{
    public function __construct(
        private readonly FamiliaConsultaService $familia,
        private readonly ProfessorConsultaService $professor,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function cardapio(User $user, string $data): array
    {
        $filhos = $this->familia->filhos($user);
        $refeicoes = [];
        $fonte = 'vazio';
        if (Schema::hasTable('alimentacao.cardapio_dia')) {
            $rows = DB::table('alimentacao.cardapio_dia')->where('data', $data)->orderBy('id')->limit(20)->get();
            foreach ($rows as $row) {
                $itens = is_string($row->refeicoes ?? null) ? (json_decode((string) $row->refeicoes, true) ?: []) : (array) ($row->refeicoes ?? []);
                foreach ($itens as $refeicao) {
                    if (! is_array($refeicao)) {
                        continue;
                    }
                    $refeicoes[] = [
                        'titulo' => (string) ($refeicao['refeicao'] ?? 'Refeição'),
                        'detalhe' => implode(', ', (array) ($refeicao['itens'] ?? [])),
                        'escola' => (string) ($row->escola ?? ''),
                        'data' => $data,
                    ];
                }
            }
            $fonte = 'alimentacao.cardapio_dia';
        }

        return [
            'data' => $refeicoes,
            'restricoes' => $this->restricoes(array_column($filhos, 'aluno_id')),
            'meta' => ['fonte' => $fonte, 'data' => $data, 'total' => count($refeicoes)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function transporte(User $user): array
    {
        $ids = array_map('intval', array_column($this->familia->filhos($user), 'aluno_id'));
        if ($ids === [] || ! Schema::hasTable('transporte_escolar.aluno_rota')) {
            return ['data' => [], 'meta' => ['fonte' => 'transporte_escolar.aluno_rota', 'total' => 0]];
        }

        $ano = (int) date('Y');
        $linhas = DB::table('transporte_escolar.aluno_rota as ar')
            ->join('transporte_escolar.rota as r', 'r.id', '=', 'ar.rota_id')
            ->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'ar.ref_cod_aluno')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'a.ref_idpes')
            ->leftJoin('transporte_escolar.ponto as pt', 'pt.id', '=', 'ar.ponto_id')
            ->where('ar.ano', $ano)
            ->whereIn('ar.ref_cod_aluno', $ids)
            ->orderBy('p.nome')
            ->get(['ar.ref_cod_aluno', 'p.nome', 'r.nome as rota', 'ar.turno', 'pt.descricao as ponto']);

        $data = [];
        foreach ($linhas as $linha) {
            $data[] = [
                'id' => (int) $linha->ref_cod_aluno,
                'titulo' => (string) $linha->nome,
                'detalhe' => trim((string) $linha->rota.' · '.(string) ($linha->ponto ?? '')),
                'turma' => (string) ($linha->turno ?? ''),
                'ano' => $ano,
            ];
        }

        return ['data' => $data, 'meta' => ['fonte' => 'transporte_escolar.aluno_rota', 'ano' => $ano, 'total' => count($data)]];
    }

    /**
     * @return array<string, mixed>
     */
    public function fila(User $user): array
    {
        return [
            'data' => [],
            'meta' => [
                'fonte' => 'pre-matricula',
                'total' => 0,
                'aviso' => 'Nenhum protocolo de pré-matrícula vinculado a esta família.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function uniforme(User $user): array
    {
        return [
            'data' => [],
            'meta' => [
                'fonte' => 'uniforme',
                'total' => 0,
                'aviso' => 'Não há entrega de uniforme registrada para os filhos.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function atendimentos(User $user): array
    {
        $ids = array_map('intval', array_column($this->familia->filhos($user), 'aluno_id'));
        if ($ids === [] || ! Schema::hasTable('atendimento.poc_registro')) {
            return ['data' => [], 'meta' => ['fonte' => 'atendimento.poc_registro', 'total' => 0]];
        }

        $data = [];
        foreach (DB::table('atendimento.poc_registro')->orderByDesc('id')->limit(200)->get() as $row) {
            $p = $this->json($row->payload ?? null);
            $alunoId = (int) ($p['aluno_id'] ?? 0);
            if (! in_array($alunoId, $ids, true)) {
                continue;
            }
            $data[] = [
                'id' => (int) $row->id,
                'titulo' => (string) ($p['aluno'] ?? $row->titulo ?? 'Atendimento'),
                'detalhe' => (string) ($p['motivo'] ?? $p['assunto'] ?? $row->tipo ?? ''),
                'status' => (string) ($p['status'] ?? $row->tipo ?? ''),
                'data' => (string) ($p['quando'] ?? $p['criado_em'] ?? ''),
            ];
        }

        return ['data' => $data, 'meta' => ['fonte' => 'atendimento.poc_registro', 'total' => count($data)]];
    }

    /**
     * @return array<string, mixed>
     */
    public function bibliotecaFamilia(User $user): array
    {
        $filhos = $this->familia->filhos($user);
        $ids = array_map('intval', array_column($filhos, 'aluno_id'));
        $nomes = array_map(static fn ($nome): string => mb_strtolower(trim((string) $nome)), array_column($filhos, 'nome'));
        $tabela = Schema::hasTable('biblioteca_escolar.poc_registro')
            ? 'biblioteca_escolar.poc_registro'
            : (Schema::hasTable('biblioteca.poc_registro') ? 'biblioteca.poc_registro' : null);
        if ($tabela === null) {
            return ['data' => [], 'meta' => ['fonte' => 'biblioteca', 'total' => 0]];
        }

        $data = [];
        foreach (DB::table($tabela)->where('tipo', 'emprestimo')->orderByDesc('id')->limit(200)->get() as $row) {
            $p = $this->json($row->payload ?? null);
            $alunoId = (int) ($p['ref_cod_aluno'] ?? $p['aluno_id'] ?? 0);
            $leitor = mb_strtolower(trim((string) ($p['leitor'] ?? '')));
            if (! in_array($alunoId, $ids, true) && ($leitor === '' || ! in_array($leitor, $nomes, true))) {
                continue;
            }
            $data[] = [
                'id' => (int) $row->id,
                'titulo' => (string) ($p['obra'] ?? $p['titulo'] ?? $row->titulo ?? 'Obra'),
                'detalhe' => (string) ($p['leitor'] ?? ''),
                'status' => empty($p['devolvido_em']) ? 'emprestado' : 'devolvido',
                'data' => (string) ($p['devolucao_prevista'] ?? ''),
            ];
        }

        return ['data' => $data, 'meta' => ['fonte' => $tabela, 'total' => count($data)]];
    }

    /**
     * @return array<string, mixed>
     */
    public function horario(User $user): array
    {
        if (! class_exists(\iEducar\Packages\BuritiHorarioAutomatico\Services\QuadroEditor::class)) {
            return ['data' => [], 'meta' => ['fonte' => 'horario', 'total' => 0, 'aviso' => 'Grade de horário indisponível.']];
        }

        $turmas = array_map('intval', array_column($this->professor->turmas($user), 'turma_id'));
        $servidor = (int) $user->id;
        $dias = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];
        $data = [];
        foreach (\iEducar\Packages\BuritiHorarioAutomatico\Services\QuadroEditor::aulas() as $aula) {
            $turmaId = (int) ($aula['turma_id'] ?? 0);
            $professorId = (int) ($aula['professor_id'] ?? 0);
            if ($professorId !== $servidor && ! in_array($turmaId, $turmas, true)) {
                continue;
            }
            $data[] = [
                'id' => (int) $aula['id'],
                'titulo' => (string) ($aula['componente'] ?? 'Aula'),
                'turma' => (string) ($aula['turma'] ?? ''),
                'detalhe' => ($dias[(int) ($aula['dia'] ?? 0)] ?? 'Dia').' · '.(string) ($aula['inicio'] ?? '').'–'.(string) ($aula['fim'] ?? ''),
            ];
        }

        return ['data' => $data, 'meta' => ['fonte' => 'horario_automatico.aula', 'total' => count($data)]];
    }

    /**
     * @return array<string, mixed>
     */
    public function eventos(): array
    {
        if (! class_exists(\iEducar\Packages\BuritiEventosFormacao\Support\PocRegistro::class)) {
            return ['data' => [], 'meta' => ['fonte' => 'eventos', 'total' => 0]];
        }

        $data = [];
        foreach (\iEducar\Packages\BuritiEventosFormacao\Support\PocRegistro::listar('evento') as $evento) {
            $p = (array) ($evento['payload'] ?? []);
            $status = (string) ($p['status'] ?? 'rascunho');
            if ($status === 'rascunho') {
                continue;
            }
            $data[] = [
                'id' => (int) $evento['id'],
                'titulo' => (string) ($evento['titulo'] ?? $p['titulo'] ?? 'Evento'),
                'local' => (string) ($p['local'] ?? ''),
                'data' => (string) ($p['inicio'] ?? ''),
                'status' => $status,
                'detalhe' => (int) ($p['vagas'] ?? 0).' vagas',
            ];
        }

        return ['data' => $data, 'meta' => ['fonte' => 'eventos_formacao.evento', 'total' => count($data)]];
    }

    /**
     * @return array<string, mixed>
     */
    public function lotacao(User $user): array
    {
        $data = [];
        foreach ($this->professor->turmas($user) as $turma) {
            $data[] = [
                'id' => (int) ($turma['turma_id'] ?? 0),
                'titulo' => (string) ($turma['nome'] ?? 'Turma'),
                'ano' => $turma['ano'] ?? null,
                'detalhe' => (string) ($turma['funcao_exercida'] ?? 'Lotação'),
                'escola' => (string) ($turma['escola_id'] ?? ''),
            ];
        }

        return ['data' => $data, 'meta' => ['fonte' => 'modules.professor_turma', 'total' => count($data)]];
    }

    /**
     * @param  list<int>  $alunoIds
     * @return list<array<string, mixed>>
     */
    private function restricoes(array $alunoIds): array
    {
        if ($alunoIds === [] || ! Schema::hasTable('alimentacao.restricao_aluno')) {
            return [];
        }

        $out = [];
        try {
            foreach (DB::table('alimentacao.restricao_aluno')->whereIn('ref_cod_aluno', $alunoIds)->limit(50)->get() as $row) {
                $out[] = [
                    'titulo' => 'Restrição alimentar',
                    'detalhe' => (string) ($row->descricao ?? $row->restricao ?? $row->alimento ?? ''),
                    'id' => (int) ($row->id ?? $row->ref_cod_aluno ?? 0),
                ];
            }
        } catch (Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(mixed $valor): array
    {
        if (is_array($valor)) {
            return $valor;
        }
        if (! is_string($valor) || $valor === '') {
            return [];
        }

        $decoded = json_decode($valor, true);

        return is_array($decoded) ? $decoded : [];
    }
}

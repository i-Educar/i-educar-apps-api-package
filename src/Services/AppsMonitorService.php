<?php

namespace iEducar\Packages\BuritiAppsApi\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leituras para o dashboard web de governança da Apps API.
 */
final class AppsMonitorService
{
    /**
     * Sessões Sanctum dos apps (somente name apps-*).
     *
     * @return list<array{
     *   id:int,name:string,abilities:?string,perfil:?string,dispositivo:?string,
     *   usuario_id:int,login:string,nome:?string,matricula:?string,
     *   created_at:?string,last_used_at:?string,expires_at:?string,expirado:bool,em_uso:bool
     * }>
     */
    public function tokensAtivos(int $limite = 200): array
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return [];
        }

        try {
            $q = DB::table('personal_access_tokens as t')
                ->leftJoin('pmieducar.usuario as u', 'u.cod_usuario', '=', 't.tokenable_id')
                ->leftJoin('portal.funcionario as f', 'f.ref_cod_pessoa_fj', '=', 't.tokenable_id')
                ->leftJoin('cadastro.pessoa as p', 'p.idpes', '=', 't.tokenable_id')
                ->where('t.name', 'like', 'apps-%')
                ->where('t.tokenable_type', 'like', '%User')
                ->orderByDesc('t.last_used_at')
                ->orderByDesc('t.created_at')
                ->limit($limite);

            $rows = $q->get([
                't.id',
                't.name',
                't.abilities',
                't.tokenable_id',
                't.created_at',
                't.last_used_at',
                't.expires_at',
                'f.matricula',
                'u.cod_usuario',
                'p.nome',
            ]);
        } catch (\Throwable) {
            try {
                $rows = DB::table('personal_access_tokens as t')
                    ->where('t.name', 'like', 'apps-%')
                    ->orderByDesc('t.last_used_at')
                    ->orderByDesc('t.created_at')
                    ->limit($limite)
                    ->get([
                        't.id',
                        't.name',
                        't.abilities',
                        't.tokenable_id',
                        't.created_at',
                        't.last_used_at',
                        't.expires_at',
                    ]);
            } catch (\Throwable) {
                return [];
            }
        }

        $agora = now();
        $out = [];
        foreach ($rows as $r) {
            $name = (string) $r->name;
            $perfil = $this->perfilDoToken($name, $r->abilities !== null ? (string) $r->abilities : null);
            $dispositivo = $this->dispositivoDoToken($name, $perfil);
            $expira = $r->expires_at ? (string) $r->expires_at : null;
            $expirado = $expira !== null && $agora->gt($expira);
            $lastUsed = $r->last_used_at !== null ? (string) $r->last_used_at : null;
            $matricula = isset($r->matricula) ? (string) $r->matricula : null;
            $login = $matricula !== null && $matricula !== ''
                ? $matricula
                : ('#'.$r->tokenable_id);

            $out[] = [
                'id' => (int) $r->id,
                'name' => $name,
                'abilities' => $r->abilities !== null ? (string) $r->abilities : null,
                'perfil' => $perfil,
                'dispositivo' => $dispositivo,
                'usuario_id' => (int) $r->tokenable_id,
                'login' => $login,
                'matricula' => $matricula,
                'nome' => isset($r->nome) && $r->nome !== null ? (string) $r->nome : null,
                'created_at' => $r->created_at !== null ? (string) $r->created_at : null,
                'last_used_at' => $lastUsed,
                'expires_at' => $expira,
                'expirado' => $expirado,
                'em_uso' => ! $expirado && $lastUsed !== null,
            ];
        }

        return $out;
    }

    /**
     * Pessoas com sessão de app (agregado por usuário) — base para suspender com evidência.
     *
     * @return list<array{
     *   usuario_id:int,login:string,nome:?string,perfis:list<string>,
     *   tokens:int,ultimo_uso:?string,dispositivos:list<string>
     * }>
     */
    public function pessoasComApp(int $limite = 100): array
    {
        $porUsuario = [];
        foreach ($this->tokensAtivos(500) as $t) {
            if ($t['expirado']) {
                continue;
            }
            $id = $t['usuario_id'];
            if (! isset($porUsuario[$id])) {
                $porUsuario[$id] = [
                    'usuario_id' => $id,
                    'login' => $t['login'],
                    'nome' => $t['nome'],
                    'perfis' => [],
                    'tokens' => 0,
                    'ultimo_uso' => null,
                    'dispositivos' => [],
                ];
            }
            $porUsuario[$id]['tokens']++;
            if ($t['perfil'] !== null && $t['perfil'] !== '' && ! in_array($t['perfil'], $porUsuario[$id]['perfis'], true)) {
                $porUsuario[$id]['perfis'][] = $t['perfil'];
            }
            if ($t['dispositivo'] !== null && $t['dispositivo'] !== '' && ! in_array($t['dispositivo'], $porUsuario[$id]['dispositivos'], true)) {
                $porUsuario[$id]['dispositivos'][] = $t['dispositivo'];
            }
            $uso = $t['last_used_at'] ?? $t['created_at'];
            if ($uso !== null && ($porUsuario[$id]['ultimo_uso'] === null || $uso > $porUsuario[$id]['ultimo_uso'])) {
                $porUsuario[$id]['ultimo_uso'] = $uso;
            }
            if ($porUsuario[$id]['nome'] === null && $t['nome'] !== null) {
                $porUsuario[$id]['nome'] = $t['nome'];
            }
        }

        $lista = array_values($porUsuario);
        usort($lista, static function (array $a, array $b): int {
            return strcmp((string) ($b['ultimo_uso'] ?? ''), (string) ($a['ultimo_uso'] ?? ''));
        });

        return array_slice($lista, 0, $limite);
    }

    /**
     * Dispositivos registrados para push (quando a tabela existir).
     *
     * @return list<array{id?:int,user_id:int,device_name:string,platform:?string,perfil:?string,last_seen_at:?string,login:?string,nome:?string}>
     */
    public function dispositivos(int $limite = 100): array
    {
        if (! Schema::hasTable('apps_api_devices')) {
            return [];
        }

        try {
            $rows = DB::table('apps_api_devices as d')
                ->leftJoin('portal.funcionario as f', 'f.ref_cod_pessoa_fj', '=', 'd.user_id')
                ->leftJoin('cadastro.pessoa as p', 'p.idpes', '=', 'd.user_id')
                ->orderByDesc('d.last_seen_at')
                ->limit($limite)
                ->get([
                    'd.id',
                    'd.user_id',
                    'd.device_name',
                    'd.platform',
                    'd.perfil',
                    'd.last_seen_at',
                    'f.matricula',
                    'p.nome',
                ]);
        } catch (\Throwable) {
            try {
                $rows = DB::table('apps_api_devices')
                    ->orderByDesc('last_seen_at')
                    ->limit($limite)
                    ->get();
            } catch (\Throwable) {
                return [];
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => isset($r->id) ? (int) $r->id : null,
                'user_id' => (int) $r->user_id,
                'device_name' => (string) $r->device_name,
                'platform' => isset($r->platform) ? (string) $r->platform : null,
                'perfil' => isset($r->perfil) ? (string) $r->perfil : null,
                'last_seen_at' => isset($r->last_seen_at) && $r->last_seen_at !== null ? (string) $r->last_seen_at : null,
                'login' => isset($r->matricula) ? (string) $r->matricula : null,
                'nome' => isset($r->nome) ? (string) $r->nome : null,
            ];
        }

        return $out;
    }

    private function perfilDoToken(string $name, ?string $abilitiesJson): ?string
    {
        if (preg_match('/^apps-(familia|professor|equipe|admin)-/i', $name, $m)) {
            return strtolower($m[1]);
        }
        if ($abilitiesJson === null || $abilitiesJson === '') {
            return null;
        }
        $decoded = json_decode($abilitiesJson, true);
        if (is_array($decoded) && isset($decoded[0]) && is_string($decoded[0])) {
            return $decoded[0];
        }

        return null;
    }

    private function dispositivoDoToken(string $name, ?string $perfil): ?string
    {
        $prefix = $perfil !== null ? 'apps-'.$perfil.'-' : 'apps-';
        if (str_starts_with($name, $prefix)) {
            $rest = substr($name, strlen($prefix));

            return $rest !== '' ? $rest : null;
        }
        if (str_starts_with($name, 'apps-')) {
            return substr($name, 5) ?: null;
        }

        return $name;
    }

    /**
     * @return list<array{id:int,login:string,nome:?string,motivo:?string,atualizado:?string,suspenso_por:?string,suspenso_em:?string}>
     */
    public function usuariosSuspensos(int $limite = 100): array
    {
        if (! Schema::hasTable('pmieducar.usuario') || ! Schema::hasTable('portal.funcionario')) {
            return [];
        }

        try {
            $rows = DB::table('pmieducar.usuario as u')
                ->join('portal.funcionario as f', 'f.ref_cod_pessoa_fj', '=', 'u.cod_usuario')
                ->leftJoin('cadastro.pessoa as p', 'p.idpes', '=', 'u.cod_usuario')
                ->where(function ($q): void {
                    $q->where('u.ativo', 0)->orWhere('f.ativo', 0);
                })
                ->orderByDesc('f.data_expiracao')
                ->orderByDesc('u.cod_usuario')
                ->limit($limite)
                ->get([
                    'u.cod_usuario as id',
                    'f.matricula as login',
                    'p.nome',
                    'f.motivo',
                    'f.data_expiracao',
                ]);
        } catch (\Throwable) {
            try {
                $rows = DB::table('pmieducar.usuario as u')
                    ->join('portal.funcionario as f', 'f.ref_cod_pessoa_fj', '=', 'u.cod_usuario')
                    ->where(function ($q): void {
                        $q->where('u.ativo', 0)->orWhere('f.ativo', 0);
                    })
                    ->orderByDesc('u.cod_usuario')
                    ->limit($limite)
                    ->get(['u.cod_usuario as id', 'f.matricula as login', 'f.motivo']);
            } catch (\Throwable) {
                return [];
            }
        }

        $auditoria = $this->ultimoAtoresSuspensao(
            $rows->pluck('id')->map(static fn ($id) => (int) $id)->all()
        );

        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r->id;
            $audit = $auditoria[$id] ?? null;
            $out[] = [
                'id' => $id,
                'login' => (string) ($r->login ?? ''),
                'nome' => isset($r->nome) ? (string) $r->nome : null,
                'motivo' => isset($r->motivo) && $r->motivo !== null && $r->motivo !== ''
                    ? (string) $r->motivo
                    : null,
                'atualizado' => isset($r->data_expiracao) && $r->data_expiracao !== null
                    ? (string) $r->data_expiracao
                    : null,
                'suspenso_por' => $audit['ator_login'] ?? null,
                'suspenso_em' => $audit['created_at'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $usuarioIds
     * @return array<int, array{ator_login:?string,created_at:?string}>
     */
    private function ultimoAtoresSuspensao(array $usuarioIds): array
    {
        if ($usuarioIds === [] || ! Schema::hasTable('apps_api.evento_governanca')) {
            return [];
        }

        try {
            $rows = DB::table('apps_api.evento_governanca')
                ->where('acao', 'suspender_usuario')
                ->whereIn('alvo_usuario_id', $usuarioIds)
                ->orderByDesc('id')
                ->get(['alvo_usuario_id', 'ator_login', 'created_at']);
        } catch (\Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $r) {
            $id = (int) $r->alvo_usuario_id;
            if (isset($map[$id])) {
                continue;
            }
            $map[$id] = [
                'ator_login' => $r->ator_login !== null ? (string) $r->ator_login : null,
                'created_at' => $r->created_at !== null ? (string) $r->created_at : null,
            ];
        }

        return $map;
    }

    /**
     * @return list<array{id:int,acao:string,ator_login:?string,alvo_login:?string,detalhe:?string,created_at:?string,meta:array<string,mixed>}>
     */
    public function historicoBloqueios(int $limite = 80): array
    {
        if (! Schema::hasTable('apps_api.evento_governanca')) {
            return [];
        }

        try {
            $rows = DB::table('apps_api.evento_governanca')
                ->orderByDesc('id')
                ->limit($limite)
                ->get();
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $meta = [];
            if (! empty($r->meta)) {
                $decoded = is_string($r->meta) ? json_decode($r->meta, true) : $r->meta;
                $meta = is_array($decoded) ? $decoded : [];
            }
            $out[] = [
                'id' => (int) $r->id,
                'acao' => (string) $r->acao,
                'ator_login' => $r->ator_login !== null ? (string) $r->ator_login : null,
                'alvo_login' => $r->alvo_login !== null ? (string) $r->alvo_login : null,
                'detalhe' => $r->detalhe !== null ? (string) $r->detalhe : null,
                'created_at' => $r->created_at !== null ? (string) $r->created_at : null,
                'meta' => $meta,
            ];
        }

        return $out;
    }

    /** @return array{tokens:int,pessoas_com_app:int,dispositivos:int,suspensos:int,eventos:int,apps_on:bool} */
    public function resumo(): array
    {
        $gov = app(AppsGovernancaService::class);
        $tokens = $this->tokensAtivos(500);
        $ativos = array_values(array_filter($tokens, static fn (array $t): bool => ! $t['expirado']));

        return [
            'tokens' => count($ativos),
            'pessoas_com_app' => count($this->pessoasComApp(500)),
            'dispositivos' => count($this->dispositivos(500)),
            'suspensos' => count($this->usuariosSuspensos(500)),
            'eventos' => $this->contarEventos(),
            'apps_on' => $gov->appsHabilitados(),
        ];
    }

    private function contarEventos(): int
    {
        if (! Schema::hasTable('apps_api.evento_governanca')) {
            return 0;
        }
        try {
            return (int) DB::table('apps_api.evento_governanca')->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}

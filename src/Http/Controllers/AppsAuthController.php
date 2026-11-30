<?php

namespace iEducar\Packages\BuritiAppsApi\Http\Controllers;

use App\User;
use iEducar\Packages\BuritiAppsApi\Services\AppsConfigService;
use iEducar\Packages\BuritiAppsApi\Services\AppsGovernancaService;
use iEducar\Packages\BuritiAppsApi\Services\AppsPerfilElegibilidade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AppsAuthController
{
    public function __construct(
        private readonly AppsGovernancaService $gov,
        private readonly AppsConfigService $config,
        private readonly AppsPerfilElegibilidade $elegibilidade,
    ) {}

    /**
     * Status público — o app Android consulta antes/depois do login.
     */
    public function status(): JsonResponse
    {
        $perfis = [];
        foreach (['familia', 'professor', 'equipe', 'admin'] as $perfil) {
            if ($this->config->featureAtiva($perfil)) {
                $perfis[] = $perfil;
            }
        }

        $indisponiveis = [];
        foreach ($this->config->avisosImpacto() as $aviso) {
            $indisponiveis[] = [
                'titulo' => $aviso['titulo'],
                'corpo' => $aviso['corpo'],
            ];
        }

        $versoes = null;
        if (class_exists(\iEducar\Packages\BuritiLagunaAmbiente\Support\EcossistemaVersao::class)) {
            $resumo = \iEducar\Packages\BuritiLagunaAmbiente\Support\EcossistemaVersao::resumo();
            $versoes = [
                'ecossistema' => $resumo['ecossistema'],
                'codinome' => $resumo['codinome'],
                'ieducar' => $resumo['ieducar'],
                'idiario' => $resumo['idiario'] ?? null,
                'php' => $resumo['php'],
                'laravel' => $resumo['laravel'],
                'postgresql' => $resumo['postgresql'],
                'nginx' => $resumo['nginx'],
            ];
        }

        return response()->json([
            'apps_habilitados' => $this->gov->appsHabilitados(),
            'require_login' => (bool) config('apps-api.require_login', true),
            'mensagem' => $this->gov->appsHabilitados() ? null : $this->gov->mensagemSuspensao(),
            'auth' => 'sanctum',
            'perfis' => $perfis,
            'features' => $this->config->estadoAtual()['features'],
            'indisponiveis' => $indisponiveis,
            'versoes' => $versoes,
            'ecossistema' => $versoes['ecossistema'] ?? (string) config('ecossistema.versao', '3.0'),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        if (! $this->gov->appsHabilitados()) {
            return response()->json([
                'message' => $this->gov->mensagemSuspensao(),
                'code' => 'apps_api_disabled',
            ], 503);
        }

        $data = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
            // Opcional: se omitido, o backend escolhe pelo vínculo real do usuário.
            'perfil' => 'nullable|in:familia,professor,equipe,admin',
            'device_name' => 'required|string|min:3|max:120',
        ]);

        /** @var User|null $user */
        $user = User::query()
            ->whereHas('employee', static fn ($q) => $q->where('matricula', $data['login']))
            ->first();

        if ($user === null || ! $this->passwordMatches($user, $data['password'])) {
            return response()->json(['message' => 'Credenciais inválidas', 'code' => 'invalid_credentials'], 401);
        }

        if (! $this->gov->usuarioPodeUsarApp($user)) {
            return response()->json(['message' => 'Usuário suspenso ou inativo', 'code' => 'user_suspended'], 403);
        }

        $featuresAtivas = [];
        foreach (AppsPerfilElegibilidade::PRIORIDADE as $candidato) {
            if ($this->config->featureAtiva($candidato)) {
                $featuresAtivas[] = $candidato;
            }
        }

        $elegiveis = $this->elegibilidade->listarElegiveis($user, $featuresAtivas);
        if ($elegiveis === []) {
            return response()->json([
                'message' => 'Nenhum perfil de app disponível para este usuário',
                'code' => 'no_eligible_perfil',
                'perfis_elegiveis' => [],
            ], 403);
        }

        $perfil = $data['perfil'] ?? null;
        if ($perfil === null || $perfil === '') {
            $perfil = $elegiveis[0];
        } elseif (! in_array($perfil, $elegiveis, true)) {
            return response()->json([
                'message' => 'Perfil não elegível para este usuário. Use um dos perfis disponíveis.',
                'code' => 'forbidden_perfil',
                'perfis_elegiveis' => $elegiveis,
            ], 403);
        }

        if (! $this->config->featureAtiva($perfil)) {
            $meta = AppsConfigService::FEATURES_META[$perfil] ?? null;

            return response()->json([
                'message' => ($meta['rotulo'] ?? $perfil).' está desabilitado na configuração da SME.',
                'code' => 'apps_feature_disabled',
                'feature' => $perfil,
                'indisponivel' => $meta['impacto'] ?? [],
                'perfis_elegiveis' => $elegiveis,
            ], 503);
        }

        // Nome canônico: apps-{perfil}-{device} — monitor/bloqueio filtram por apps-%
        $tokenName = 'apps-'.$perfil.'-'.$data['device_name'];
        if (method_exists($user, 'tokens')) {
            $user->tokens()
                ->where(function ($q) use ($tokenName, $data): void {
                    $q->where('name', $tokenName)
                        ->orWhere('name', $data['device_name']); // legado sem prefixo
                })
                ->delete();
        }

        $ttl = (int) config('apps-api.token_ttl_minutes', 60 * 24 * 30);
        $expires = $ttl > 0 ? now()->addMinutes($ttl) : null;
        $token = $user->createToken($tokenName, [$perfil], $expires);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'perfil' => $perfil,
            'perfil_automatico' => ! isset($data['perfil']) || $data['perfil'] === null || $data['perfil'] === '',
            'perfis_elegiveis' => $elegiveis,
            'expires_at' => $expires?->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'nome' => $user->name,
                'login' => $user->login,
                'email' => $user->email,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user !== null && method_exists($user, 'currentAccessToken')) {
            $user->currentAccessToken()?->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $n = 0;
        if (method_exists($user, 'tokens')) {
            $n = (int) $user->tokens()->count();
            $user->tokens()->delete();
        }

        return response()->json(['ok' => true, 'tokens_revogados' => $n]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $abilities = [];
        if (method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
            $abilities = $user->currentAccessToken()->abilities ?? [];
        }

        $featuresAtivas = [];
        foreach (AppsPerfilElegibilidade::PRIORIDADE as $candidato) {
            if ($this->config->featureAtiva($candidato)) {
                $featuresAtivas[] = $candidato;
            }
        }
        $elegiveis = $this->elegibilidade->listarElegiveis($user, $featuresAtivas);

        // Privacidade: só dados do próprio usuário + perfil do token atual
        return response()->json([
            'id' => $user->id,
            'nome' => $user->name,
            'login' => $user->login,
            'email' => $user->email,
            'perfil' => $abilities[0] ?? null,
            'perfis_elegiveis' => $elegiveis,
            'ativo' => $this->gov->usuarioPodeUsarApp($user),
            'apps_habilitados' => $this->gov->appsHabilitados(),
        ]);
    }

    /**
     * Troca o perfil do token atual sem reenviar senha (ex.: admin ↔ equipe).
     */
    public function trocarPerfil(Request $request): JsonResponse
    {
        if (! $this->gov->appsHabilitados()) {
            return response()->json([
                'message' => $this->gov->mensagemSuspensao(),
                'code' => 'apps_api_disabled',
            ], 503);
        }

        $data = $request->validate([
            'perfil' => 'required|in:familia,professor,equipe,admin',
            'device_name' => 'nullable|string|min:3|max:120',
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! $this->gov->usuarioPodeUsarApp($user)) {
            return response()->json(['message' => 'Usuário suspenso ou inativo', 'code' => 'user_suspended'], 403);
        }

        $featuresAtivas = [];
        foreach (AppsPerfilElegibilidade::PRIORIDADE as $candidato) {
            if ($this->config->featureAtiva($candidato)) {
                $featuresAtivas[] = $candidato;
            }
        }
        $elegiveis = $this->elegibilidade->listarElegiveis($user, $featuresAtivas);
        $perfil = $data['perfil'];
        if (! in_array($perfil, $elegiveis, true)) {
            return response()->json([
                'message' => 'Perfil não elegível para este usuário',
                'code' => 'forbidden_perfil',
                'perfis_elegiveis' => $elegiveis,
            ], 403);
        }
        if (! $this->config->featureAtiva($perfil)) {
            return response()->json([
                'message' => 'Perfil desabilitado na configuração da SME',
                'code' => 'apps_feature_disabled',
                'feature' => $perfil,
                'perfis_elegiveis' => $elegiveis,
            ], 503);
        }

        $device = $data['device_name'] ?? null;
        if ($device === null || $device === '') {
            $current = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            $name = $current?->name ?? 'apps-device';
            $device = preg_replace('/^apps-(familia|professor|equipe|admin)-/', '', (string) $name) ?: 'mobile';
        }

        if (method_exists($user, 'currentAccessToken')) {
            $user->currentAccessToken()?->delete();
        }

        $tokenName = 'apps-'.$perfil.'-'.$device;
        $ttl = (int) config('apps-api.token_ttl_minutes', 60 * 24 * 30);
        $expires = $ttl > 0 ? now()->addMinutes($ttl) : null;
        $token = $user->createToken($tokenName, [$perfil], $expires);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'perfil' => $perfil,
            'perfis_elegiveis' => $elegiveis,
            'expires_at' => $expires?->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'nome' => $user->name,
                'login' => $user->login,
                'email' => $user->email,
            ],
        ]);
    }

    private function passwordMatches(User $user, string $plain): bool
    {
        $hash = (string) $user->getAuthPassword();

        if ($hash === '') {
            return false;
        }

        if (Hash::check($plain, $hash)) {
            return true;
        }

        return md5($plain) === $hash;
    }
}

<?php

namespace iEducar\Packages\BuritiAppsApi\Services;

use App\Models\LegacyGeneralConfiguration;
use App\Services\iDiarioService;
use Exception;
use GuzzleHttp\Client;

/**
 * Encaminha ao i-Diário as operações do professor já autorizadas na lotação.
 */
final class DiarioProfessorApp
{
    /**
     * @return array<string, mixed>
     */
    public function consultar(int $servidorId, int $turmaId, ?string $componenteId, ?string $etapa): array
    {
        $diario = $this->diario();
        if ($diario === null) {
            return ['ok' => false, 'message' => 'i-Diário não configurado.'];
        }

        try {
            return $diario->consultarDiarioApp(array_filter([
                'teacher_id' => $servidorId,
                'turma_id' => $turmaId,
                'componente_id' => $componenteId,
                'etapa' => $etapa,
            ], static fn ($valor) => $valor !== null && $valor !== ''));
        } catch (Exception $e) {
            return ['ok' => false, 'message' => $this->mensagem($e)];
        }
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function gravar(string $acao, int $servidorId, array $dados): array
    {
        $diario = $this->diario();
        if ($diario === null) {
            return ['ok' => false, 'message' => 'i-Diário não configurado.'];
        }

        $dados['teacher_id'] = $servidorId;

        try {
            return $diario->gravarDiarioApp($acao, $dados);
        } catch (Exception $e) {
            return ['ok' => false, 'message' => $this->mensagem($e)];
        }
    }

    private function diario(): ?iDiarioService
    {
        if (! iDiarioService::hasIdiarioConfigurations()) {
            return null;
        }

        $config = LegacyGeneralConfiguration::query()
            ->whereHas('institution', static fn ($q) => $q->where('ativo', 1))
            ->whereNotNull('url_novo_educacao')
            ->where('url_novo_educacao', '!=', '')
            ->whereNotNull('token_novo_educacao')
            ->where('token_novo_educacao', '!=', '')
            ->first();

        if ($config === null || $config->institution === null) {
            return null;
        }

        return new iDiarioService($config->institution, new Client(['timeout' => 25]));
    }

    private function mensagem(Exception $e): string
    {
        if (method_exists($e, 'getResponse') && $e->getResponse()) {
            $decoded = json_decode((string) $e->getResponse()->getBody(), true);
            if (is_array($decoded) && ! empty($decoded['message'])) {
                return (string) $decoded['message'];
            }
        }

        return $e->getMessage();
    }
}

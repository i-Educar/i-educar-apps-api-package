<?php

namespace iEducar\Packages\BuritiAppsApi\Services;

use App\Models\LegacyGeneralConfiguration;
use App\Services\iDiarioService;
use GuzzleHttp\Client;
use Throwable;

/**
 * Envia ao i-Diário a chamada ou a nota que já passou no escopo do professor.
 * Se o diário estiver fora, o evento permanece na fila para a próxima conexão.
 */
final class EfetivacaoLancamentoDiario
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok:bool,message:string}
     */
    public function efetivar(string $tipo, array $payload, int $servidorId): array
    {
        if (! in_array($tipo, ['chamada', 'notas'], true)) {
            return ['ok' => true, 'message' => 'Evento sem gravação no diário.'];
        }

        $diario = $this->diario();
        if ($diario === null) {
            return ['ok' => false, 'message' => 'i-Diário não configurado. O lançamento permanece na fila.'];
        }

        $corpo = $payload;
        $corpo['tipo'] = $tipo;
        $corpo['teacher_id'] = $servidorId;
        if ($tipo === 'chamada' && ! empty($payload['componente_id'])) {
            $corpo['discipline_id'] = $payload['componente_id'];
        }

        try {
            $resposta = $diario->efetivarLancamentoApp($corpo);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return [
            'ok' => (bool) ($resposta['ok'] ?? false),
            'message' => (string) ($resposta['message'] ?? ($resposta['ok'] ?? false ? 'Efetivado no diário.' : 'O diário não efetivou o lançamento.')),
        ];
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
}

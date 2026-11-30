<?php

namespace iEducar\Packages\BuritiAppsApi\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Operações da equipe técnica no app unificado (almox, biblioteca, ACT…).
 * Orquestra pacotes de domínio sem duplicar regras.
 */
final class EquipeOperacaoService
{
    /** @return array<string, mixed> */
    public function painel(): array
    {
        return [
            'modulos' => [
                'almoxarifado' => class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class),
                'biblioteca' => Schema::hasTable('biblioteca_escolar.poc_registro')
                    || Schema::hasTable('biblioteca.poc_registro')
                    || $this->temSchema('biblioteca_escolar')
                    || $this->temSchema('biblioteca'),
                'contratacoes' => class_exists(\iEducar\Packages\BuritiContratacoesTemporarias\Services\PocRegistro::class)
                    || $this->temSchema('contratacoes_temporarias')
                    || $this->temSchema('contratacoes'),
                'assinatura' => class_exists(\iEducar\Packages\BuritiAssinaturaDigital\Support\Processos::class),
            ],
            'atalhos' => [
                ['chave' => 'almox.qr', 'rotulo' => 'Ler QR de remessa', 'path' => '/equipe/almox/confirmar'],
                ['chave' => 'almox.pedidos', 'rotulo' => 'Pedidos / notas', 'path' => '/equipe/almox/pedidos'],
                ['chave' => 'almox.etiquetas', 'rotulo' => 'Etiquetas', 'path' => '/equipe/almox/pedidos/{id}/etiquetas'],
                ['chave' => 'biblioteca', 'rotulo' => 'Empréstimos', 'path' => '/equipe/biblioteca/emprestimos'],
                ['chave' => 'act', 'rotulo' => 'Contratações', 'path' => '/equipe/contratacoes/processos'],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function almoxPedidos(int $limite = 80): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PocRegistro::class)) {
            return [];
        }
        $out = [];
        foreach (\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PocRegistro::listar('pedido', $limite) as $r) {
            $p = $r['payload'] ?? [];
            $out[] = [
                'id' => (int) $r['id'],
                'escola' => (string) ($p['escola'] ?? '—'),
                'status' => (string) ($p['status'] ?? ''),
                'itens' => count($p['itens'] ?? []),
                'setor' => (string) ($p['setor'] ?? ''),
                'solicitante' => (string) ($p['solicitante'] ?? ''),
                'fechado_em' => (string) ($p['fechado_em'] ?? ''),
                'qr_token' => ! empty($p['qr_token']),
                'created_at' => (string) ($r['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function almoxPedido(int $id): ?array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return null;
        }
        try {
            $pedido = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::obter($id);
        } catch (Throwable) {
            return null;
        }
        $p = $pedido['payload'] ?? [];

        return [
            'id' => (int) $pedido['id'],
            'status' => (string) ($p['status'] ?? ''),
            'escola' => (string) ($p['escola'] ?? '—'),
            'setor' => (string) ($p['setor'] ?? ''),
            'solicitante' => (string) ($p['solicitante'] ?? ''),
            'itens' => array_values($p['itens'] ?? []),
            'itens_nao_atendidos' => array_values($p['itens_nao_atendidos'] ?? []),
            'assinaturas' => $p['assinaturas'] ?? [],
            'baixa_estoque' => ! empty($p['baixa_estoque']),
            'nota_url' => url('/almoxarifado-escolar/pedidos/'.$id.'/nota'),
            'pdf_url' => url('/almoxarifado-escolar/pedidos/'.$id.'/nota/pdf'),
        ];
    }

    /** @return array<string, mixed> */
    public function almoxQr(int $id): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        try {
            $emit = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::emitir($id);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return [
            'ok' => true,
            'pedido_id' => $emit['pedido_id'],
            'token' => $emit['token'],
            'codigo' => $emit['codigo'],
            'url_confirmacao' => $emit['url'],
            'api_path' => $emit['api_path'] ?? '/api/apps/v1/equipe/almox/confirmar',
            'api_method' => $emit['api_method'] ?? 'POST',
            'escola' => $emit['escola'],
            'status' => $emit['status'],
            'itens' => $emit['itens'],
            // Canônico para o APP: POST autenticado + permissão de entrega.
            'payload_scan' => $emit['payload_scan'] ?? [
                'tipo' => 'almox_confirmar_recebimento',
                'token' => $emit['token'],
                'endpoint' => '/api/apps/v1/equipe/almox/confirmar',
                'metodo' => 'POST',
            ],
        ];
    }

    /** @return array{ok:bool,message:string,pedido_id?:int,code?:string} */
    public function almoxConfirmarPorToken(string $token, ?int $usuarioId = null): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        $token = trim($token);
        $pedidoId = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::validarToken($token);
        if ($pedidoId === null) {
            return ['ok' => false, 'message' => 'QR/token inválido ou expirado', 'code' => 'token_invalido'];
        }
        if ($usuarioId === null || $usuarioId < 1) {
            return ['ok' => false, 'message' => 'Usuário não autenticado', 'code' => 'nao_autenticado', 'pedido_id' => $pedidoId];
        }
        if (class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Support\PermissoesAlmoxarifado::class)
            && class_exists(\App\User::class)) {
            $user = \App\User::query()->find($usuarioId);
            if (! $user instanceof \App\User
                || ! \iEducar\Packages\BuritiAlmoxarifadoEscolar\Support\PermissoesAlmoxarifado::podeAssinar($user, 'entrega')) {
                return [
                    'ok' => false,
                    'message' => 'Sem permissão para confirmar entrega (assinatura via QR/API)',
                    'code' => 'sem_permissao_entrega',
                    'pedido_id' => $pedidoId,
                ];
            }
        }
        $ok = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::confirmarRecebimento($token, $usuarioId);

        return $ok
            ? ['ok' => true, 'message' => 'Recebimento confirmado (entrega)', 'pedido_id' => $pedidoId]
            : ['ok' => false, 'message' => 'Não foi possível confirmar o recebimento', 'pedido_id' => $pedidoId];
    }

    /**
     * Assina etapa do pedido (APP) — mesmos gates da web.
     *
     * @return array{ok:bool,message:string,pedido_id?:int,code?:string}
     */
    public function almoxAssinarEtapa(int $pedidoId, string $etapa, int $usuarioId, ?string $observacao = null): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        if (! class_exists(\App\User::class)) {
            return ['ok' => false, 'message' => 'Usuário indisponível', 'code' => 'nao_autenticado'];
        }
        $user = \App\User::query()->find($usuarioId);
        if (! $user instanceof \App\User) {
            return ['ok' => false, 'message' => 'Usuário não autenticado', 'code' => 'nao_autenticado'];
        }
        if (! \iEducar\Packages\BuritiAlmoxarifadoEscolar\Support\PermissoesAlmoxarifado::podeAssinar($user, $etapa)) {
            return [
                'ok' => false,
                'message' => 'Sem permissão para a etapa '.$etapa,
                'code' => 'sem_permissao_etapa',
                'pedido_id' => $pedidoId,
            ];
        }
        $dados = [
            'id' => (int) $user->getAuthIdentifier(),
            'nome' => (string) ($user->name ?? $user->login ?? $user->email ?? 'Usuário'),
            'login' => isset($user->login) ? (string) $user->login : null,
        ];
        try {
            \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::assinar(
                $pedidoId,
                $etapa,
                $dados['nome'],
                $observacao,
                $dados['id'],
                $dados['login'],
            );
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pedido_id' => $pedidoId];
        }

        return [
            'ok' => true,
            'message' => 'Etapa registrada',
            'pedido_id' => $pedidoId,
            'etapa' => $etapa,
        ];
    }

    /** @return array<string, mixed> */
    public function almoxEtiquetas(int $id): array
    {
        $pedido = $this->almoxPedido($id);
        if ($pedido === null) {
            return ['ok' => false, 'message' => 'Pedido não encontrado'];
        }
        $etiquetas = [];
        foreach ($pedido['itens'] as $i => $item) {
            $etiquetas[] = [
                'seq' => $i + 1,
                'sku' => (string) ($item['sku'] ?? ''),
                'titulo' => (string) ($item['titulo'] ?? ''),
                'quantidade' => (int) ($item['quantidade'] ?? 1),
                'escola' => $pedido['escola'],
                'pedido_id' => $id,
                'codigo_barras' => strtoupper((string) ($item['sku'] ?? 'PED'.$id.'-'.($i + 1))),
            ];
        }

        return [
            'ok' => true,
            'pedido_id' => $id,
            'escola' => $pedido['escola'],
            'etiquetas' => $etiquetas,
            'print_url' => url('/almoxarifado-escolar/pedidos/'.$id.'/etiquetas'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function almoxSaldos(int $limite = 100): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PocRegistro::class)) {
            return [];
        }
        $out = [];
        foreach (\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PocRegistro::listar('item', $limite) as $r) {
            $p = $r['payload'] ?? [];
            $out[] = [
                'id' => (int) $r['id'],
                'sku' => (string) ($p['sku'] ?? $r['titulo'] ?? ''),
                'titulo' => (string) ($p['titulo'] ?? $r['titulo'] ?? ''),
                'saldo' => (int) ($p['saldo'] ?? 0),
                'minimo' => (int) ($p['minimo'] ?? 0),
                'unidade' => (string) ($p['unidade'] ?? 'un'),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function bibliotecaEmprestimos(int $limite = 80): array
    {
        $tabela = null;
        foreach (['biblioteca_escolar.poc_registro', 'biblioteca.poc_registro'] as $cand) {
            if (Schema::hasTable($cand)) {
                $tabela = $cand;
                break;
            }
        }
        if ($tabela === null) {
            return [];
        }
        $out = [];
        try {
            $rows = DB::table($tabela)->where('tipo', 'emprestimo')->orderByDesc('id')->limit($limite)->get();
        } catch (Throwable) {
            return [];
        }
        foreach ($rows as $r) {
            $p = is_string($r->payload ?? null) ? (json_decode((string) $r->payload, true) ?: []) : (array) ($r->payload ?? []);
            $out[] = [
                'id' => (int) $r->id,
                'titulo' => (string) ($p['titulo'] ?? $r->titulo ?? ''),
                'leitor' => (string) ($p['leitor'] ?? ''),
                'status' => (string) ($p['status'] ?? (empty($p['devolvido_em']) ? 'emprestado' : 'devolvido')),
                'emprestado_em' => (string) ($p['emprestado_em'] ?? ''),
                'previsto_em' => (string) ($p['devolucao_prevista'] ?? $p['previsto_em'] ?? ''),
                'devolvido_em' => (string) ($p['devolvido_em'] ?? ''),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function contratacoesProcessos(int $limite = 40): array
    {
        $regClass = \iEducar\Packages\BuritiContratacoesTemporarias\Services\PocRegistro::class;
        if (! class_exists($regClass)) {
            return [];
        }
        $out = [];
        foreach ($regClass::listar('processo', $limite) as $r) {
            $p = $r['payload'] ?? [];
            $out[] = [
                'id' => (int) $r['id'],
                'titulo' => (string) ($p['titulo'] ?? $r['titulo'] ?? ''),
                'area' => (string) ($p['area'] ?? ''),
                'status' => (string) ($p['status'] ?? ''),
                'publicado' => ! empty($p['publicado']),
                'url' => url('/contratacoes-temporarias/processos/'.$r['id']),
            ];
        }

        return $out;
    }

    /**
     * Abre carrinho (pedido em status carrinho) para a equipe.
     *
     * @return array{ok:bool,message:string,pedido_id?:int,pedido?:array<string,mixed>,code?:string}
     */
    public function almoxAbrirCarrinho(
        int $usuarioId,
        string $escola,
        ?string $setor = null,
        ?string $solicitante = null,
    ): array {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível', 'code' => 'modulo_ausente'];
        }
        if (! $this->usuarioPodeOperarAlmox($usuarioId, 'aceite')) {
            return ['ok' => false, 'message' => 'Sem permissão para abrir carrinho', 'code' => 'sem_permissao_etapa'];
        }
        $user = \App\User::query()->find($usuarioId);
        $nome = $solicitante !== null && trim($solicitante) !== ''
            ? trim($solicitante)
            : ($user ? (string) ($user->name ?? $user->login ?? 'Equipe') : 'Equipe');
        try {
            $aberto = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::abrir(
                $escola,
                $nome,
                $usuarioId,
                $setor,
            );
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $id = (int) ($aberto['id'] ?? 0);
        $pedido = $this->almoxPedido($id);

        return [
            'ok' => true,
            'message' => 'Carrinho #'.$id.' aberto',
            'pedido_id' => $id,
            'pedido' => $pedido,
        ];
    }

    /**
     * Inclui item no carrinho aberto.
     *
     * @return array{ok:bool,message:string,pedido_id?:int,pedido?:array<string,mixed>,code?:string}
     */
    public function almoxAdicionarItem(
        int $pedidoId,
        int $usuarioId,
        string $titulo,
        int $quantidade = 1,
        ?string $sku = null,
    ): array {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível', 'code' => 'modulo_ausente'];
        }
        if (! $this->usuarioPodeOperarAlmox($usuarioId, 'aceite')) {
            return ['ok' => false, 'message' => 'Sem permissão para editar carrinho', 'code' => 'sem_permissao_etapa', 'pedido_id' => $pedidoId];
        }
        try {
            \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::adicionarItem(
                $pedidoId,
                (string) ($sku ?? ''),
                $titulo,
                max(1, $quantidade),
            );
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pedido_id' => $pedidoId];
        }

        return [
            'ok' => true,
            'message' => 'Item adicionado ao carrinho',
            'pedido_id' => $pedidoId,
            'pedido' => $this->almoxPedido($pedidoId),
        ];
    }

    /** @return array{ok:bool,message:string,pedido_id?:int,code?:string} */
    public function almoxFechar(int $pedidoId, int $usuarioId): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        if (! $this->usuarioPodeOperarAlmox($usuarioId, 'aceite')) {
            return ['ok' => false, 'message' => 'Sem permissão para fechar/solicitar pedido', 'code' => 'sem_permissao_etapa', 'pedido_id' => $pedidoId];
        }
        try {
            \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::fechar($pedidoId);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pedido_id' => $pedidoId];
        }

        return ['ok' => true, 'message' => 'Pedido fechado/solicitado', 'pedido_id' => $pedidoId];
    }

    /** @return array{ok:bool,message:string,pedido_id?:int,code?:string} */
    public function almoxMarcarSeparado(int $pedidoId, int $usuarioId): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        if (! $this->usuarioPodeOperarAlmox($usuarioId, 'separacao')) {
            return ['ok' => false, 'message' => 'Sem permissão para separação', 'code' => 'sem_permissao_etapa', 'pedido_id' => $pedidoId];
        }
        $user = \App\User::query()->find($usuarioId);
        $nome = $user ? (string) ($user->name ?? $user->login ?? 'Operador') : 'Operador';
        try {
            \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::marcarSeparado($pedidoId, $nome);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pedido_id' => $pedidoId];
        }

        return ['ok' => true, 'message' => 'Pedido marcado como separado', 'pedido_id' => $pedidoId];
    }

    /** @return array{ok:bool,message:string,pedido_id?:int,code?:string} */
    public function almoxMarcarEmTransito(int $pedidoId, int $usuarioId): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        if (! $this->usuarioPodeOperarAlmox($usuarioId, 'entrega')) {
            return ['ok' => false, 'message' => 'Sem permissão para marcar em trânsito', 'code' => 'sem_permissao_etapa', 'pedido_id' => $pedidoId];
        }
        try {
            \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::marcarEmTransito($pedidoId);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pedido_id' => $pedidoId];
        }

        return ['ok' => true, 'message' => 'Pedido em trânsito', 'pedido_id' => $pedidoId];
    }

    /**
     * @return array{ok:bool,message:string,id?:int,code?:string}
     */
    public function bibliotecaDevolver(int $emprestimoId): array
    {
        $tabela = $this->bibliotecaTabela();
        if ($tabela === null) {
            return ['ok' => false, 'message' => 'Schema biblioteca ausente', 'code' => 'modulo_ausente'];
        }
        try {
            DB::transaction(function () use ($tabela, $emprestimoId): void {
                $empRow = DB::table($tabela)->where('id', $emprestimoId)->lockForUpdate()->first();
                if ($empRow === null || (string) $empRow->tipo !== 'emprestimo') {
                    throw new \RuntimeException('Empréstimo não encontrado.');
                }
                $p = is_string($empRow->payload ?? null) ? (json_decode((string) $empRow->payload, true) ?: []) : (array) ($empRow->payload ?? []);
                if (! empty($p['devolvido_em'])) {
                    throw new \RuntimeException('Este empréstimo já foi devolvido.');
                }
                $p['devolvido_em'] = date('Y-m-d');
                DB::table($tabela)->where('id', $emprestimoId)->update([
                    'payload' => json_encode($p, JSON_UNESCAPED_UNICODE),
                ]);
                $obraId = (int) ($p['obra_id'] ?? 0);
                if ($obraId > 0) {
                    $obraRow = DB::table($tabela)->where('id', $obraId)->lockForUpdate()->first();
                    if ($obraRow !== null && (string) $obraRow->tipo === 'acervo') {
                        $op = is_string($obraRow->payload ?? null) ? (json_decode((string) $obraRow->payload, true) ?: []) : (array) ($obraRow->payload ?? []);
                        $exemplares = max(0, (int) ($op['exemplares'] ?? 0));
                        $disponiveis = max(0, (int) ($op['disponiveis'] ?? 0));
                        $op['disponiveis'] = min($exemplares, $disponiveis + 1);
                        $op['exemplares'] = $exemplares;
                        DB::table($tabela)->where('id', $obraId)->update([
                            'payload' => json_encode($op, JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                }
            });
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'id' => $emprestimoId];
        }

        return ['ok' => true, 'message' => 'Devolução registrada', 'id' => $emprestimoId];
    }

    /**
     * Empréstimo simplificado para o app (obra_id + leitor texto).
     *
     * @return array{ok:bool,message:string,id?:int,code?:string}
     */
    public function bibliotecaEmprestar(int $obraId, string $leitor, int $dias = 7): array
    {
        $tabela = $this->bibliotecaTabela();
        if ($tabela === null) {
            return ['ok' => false, 'message' => 'Schema biblioteca ausente', 'code' => 'modulo_ausente'];
        }
        $leitor = trim($leitor);
        if ($obraId < 1 || $leitor === '') {
            return ['ok' => false, 'message' => 'obra_id e leitor são obrigatórios', 'code' => 'validacao'];
        }
        $dias = max(1, min(60, $dias));
        $empId = 0;
        try {
            DB::transaction(function () use ($tabela, $obraId, $leitor, $dias, &$empId): void {
                $row = DB::table($tabela)->where('id', $obraId)->lockForUpdate()->first();
                if ($row === null || (string) $row->tipo !== 'acervo') {
                    throw new \RuntimeException('Obra do acervo não encontrada.');
                }
                $p = is_string($row->payload ?? null) ? (json_decode((string) $row->payload, true) ?: []) : (array) ($row->payload ?? []);
                $exemplares = max(0, (int) ($p['exemplares'] ?? 0));
                $disponiveis = max(0, (int) ($p['disponiveis'] ?? $exemplares));
                if ($disponiveis < 1 && $exemplares > 0) {
                    throw new \RuntimeException('Sem exemplar disponível.');
                }
                if ($exemplares > 0) {
                    $p['disponiveis'] = max(0, $disponiveis - 1);
                    $p['exemplares'] = $exemplares;
                    DB::table($tabela)->where('id', $obraId)->update([
                        'payload' => json_encode($p, JSON_UNESCAPED_UNICODE),
                    ]);
                }
                $tituloObra = (string) ($p['titulo'] ?? $row->titulo ?? 'Obra');
                $payloadEmp = [
                    'obra_id' => $obraId,
                    'obra' => $tituloObra,
                    'titulo' => $tituloObra,
                    'leitor' => $leitor,
                    'emprestado_em' => date('Y-m-d'),
                    'devolucao_prevista' => date('Y-m-d', strtotime("+{$dias} days")),
                    'devolvido_em' => null,
                    'origem' => 'apps-api',
                ];
                $empId = (int) DB::table($tabela)->insertGetId([
                    'tipo' => 'emprestimo',
                    'titulo' => mb_substr($tituloObra, 0, 180),
                    'meta' => $leitor,
                    'payload' => json_encode($payloadEmp, JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Empréstimo registrado', 'id' => $empId];
    }

    private function usuarioPodeOperarAlmox(int $usuarioId, string $etapa): bool
    {
        if (! class_exists(\App\User::class)
            || ! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Support\PermissoesAlmoxarifado::class)) {
            return $usuarioId > 0;
        }
        $user = \App\User::query()->find($usuarioId);

        return $user instanceof \App\User
            && \iEducar\Packages\BuritiAlmoxarifadoEscolar\Support\PermissoesAlmoxarifado::podeAssinar($user, $etapa);
    }

    private function bibliotecaTabela(): ?string
    {
        foreach (['biblioteca_escolar.poc_registro', 'biblioteca.poc_registro'] as $cand) {
            if (Schema::hasTable($cand)) {
                return $cand;
            }
        }

        return null;
    }

    private function temSchema(string $schema): bool
    {
        try {
            return (bool) DB::selectOne(
                'select 1 from information_schema.schemata where schema_name = ? limit 1',
                [$schema]
            );
        } catch (Throwable) {
            return false;
        }
    }
}

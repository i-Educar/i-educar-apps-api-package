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
            $p = is_array($r['payload'] ?? null) ? $r['payload'] : [];
            $status = (string) ($p['status'] ?? '');
            $rotulo = class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)
                ? \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::rotuloStatus($status, $p)
                : $status;
            $norm = class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)
                ? \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::normalizarStatus($status)
                : $status;
            $out[] = [
                'id' => (int) $r['id'],
                'escola' => (string) ($p['escola'] ?? '—'),
                'status' => $status,
                'status_rotulo' => $rotulo,
                'aberto' => $norm !== 'conferido',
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
    public function almoxPedido(int $id, ?\App\User $user = null): ?array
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

        $out = [
            'id' => (int) $pedido['id'],
            'status' => (string) ($p['status'] ?? ''),
            'status_rotulo' => \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::rotuloStatus((string) ($p['status'] ?? ''), $p),
            'escola' => (string) ($p['escola'] ?? '—'),
            'setor' => (string) ($p['setor'] ?? ''),
            'solicitante' => (string) ($p['solicitante'] ?? ''),
            'itens' => array_values($p['itens'] ?? []),
            'itens_nao_atendidos' => array_values($p['itens_nao_atendidos'] ?? []),
            'assinaturas' => $p['assinaturas'] ?? [],
            'baixa_estoque' => ! empty($p['baixa_estoque']),
            'nota_url' => url('/almoxarifado-escolar/pedidos/'.$id.'/nota'),
            'pdf_url' => url('/almoxarifado-escolar/pedidos/'.$id.'/nota/pdf'),
            'acoes' => [],
            'pode_fora_catalogo' => false,
        ];
        if ($user instanceof \App\User) {
            $out['acoes'] = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::acoesPara($user, $p);
            $out['pode_fora_catalogo'] = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Support\PermissoesAlmoxarifado::podePedidoForaCatalogo($user);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function almoxQr(int $id, ?int $usuarioId = null): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        if ($usuarioId === null || $usuarioId < 1) {
            return ['ok' => false, 'message' => 'Usuário não autenticado', 'code' => 'nao_autenticado', 'pedido_id' => $id];
        }
        $recusa = $this->recusarSeAcaoIndisponivel($id, $usuarioId, 'qr');
        if ($recusa !== null) {
            return $recusa;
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
            // Canônico para o APP: POST autenticado avança só a próxima etapa.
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
        try {
            $resultado = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\QrCodeRemessa::confirmarRecebimento($token, $usuarioId);
        } catch (\RuntimeException $e) {
            $code = str_contains($e->getMessage(), 'Sem permissão') ? 'sem_permissao_etapa' : 'operacao_erro';
            if (str_contains($e->getMessage(), 'inválido') || str_contains($e->getMessage(), 'expirado')) {
                $code = 'token_invalido';
            }

            return [
                'ok' => false,
                'message' => $e->getMessage(),
                'code' => $code,
                'pedido_id' => $pedidoId,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pedido_id' => $pedidoId];
        }

        return [
            'ok' => true,
            'message' => (string) ($resultado['message'] ?? 'Etapa avançada'),
            'pedido_id' => (int) ($resultado['pedido_id'] ?? $pedidoId),
            'etapa' => (string) ($resultado['etapa'] ?? ''),
            'status' => (string) ($resultado['status'] ?? ''),
            'assinatura' => (bool) ($resultado['assinatura'] ?? false),
        ];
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
        $recusa = $this->recusarSeAcaoIndisponivel($pedidoId, $usuarioId, 'assinar', $etapa);
        if ($recusa !== null) {
            return $recusa;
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
    public function almoxEtiquetas(int $id, ?int $usuarioId = null): array
    {
        if ($usuarioId === null || $usuarioId < 1) {
            return ['ok' => false, 'message' => 'Usuário não autenticado', 'code' => 'nao_autenticado', 'pedido_id' => $id];
        }
        $recusa = $this->recusarSeAcaoIndisponivel($id, $usuarioId, 'qr');
        if ($recusa !== null) {
            return $recusa;
        }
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
    public function bibliotecaAcervo(int $limite = 200): array
    {
        $tabela = $this->bibliotecaTabela();
        if ($tabela === null) {
            return [];
        }
        $out = [];
        foreach (DB::table($tabela)->where('tipo', 'acervo')->orderBy('titulo')->limit($limite)->get() as $row) {
            $p = is_string($row->payload ?? null) ? (json_decode((string) $row->payload, true) ?: []) : (array) ($row->payload ?? []);
            $exemplares = max(0, (int) ($p['exemplares'] ?? 0));
            $ativos = $this->contarEmprestimosAtivosObra($tabela, (int) $row->id);
            $out[] = [
                'id' => (int) $row->id,
                'titulo' => (string) ($p['titulo'] ?? $row->titulo ?? 'Obra'),
                'autor' => (string) ($p['autor'] ?? $row->meta ?? ''),
                'disponiveis' => max(0, $exemplares - $ativos),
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
     * Listas da tela de abertura: escolas, setores e solicitantes da unidade.
     *
     * @return array{ok:bool,message?:string,code?:string,data?:array<string,mixed>}
     */
    public function almoxFormularioCarrinho(\App\User $user): array
    {
        $classe = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\AberturaCarrinho::class;
        if (! class_exists($classe)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível', 'code' => 'modulo_ausente'];
        }

        return [
            'ok' => true,
            'data' => $classe::formulario($user),
        ];
    }

    /**
     * Abre carrinho com as mesmas regras da tela web.
     *
     * @return array{ok:bool,message:string,pedido_id?:int,pedido?:array<string,mixed>,code?:string}
     */
    public function almoxAbrirCarrinho(
        int $usuarioId,
        string $escola,
        string $setor,
        int $solicitanteId = 0,
    ): array {
        $classe = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\AberturaCarrinho::class;
        if (! class_exists($classe)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível', 'code' => 'modulo_ausente'];
        }
        $user = \App\User::query()->find($usuarioId);
        if (! $user instanceof \App\User) {
            return ['ok' => false, 'message' => 'Não autenticado', 'code' => 'nao_autenticado'];
        }
        try {
            $aberto = $classe::abrir($user, $escola, $setor, $solicitanteId);
        } catch (\RuntimeException $e) {
            $code = str_contains($e->getMessage(), 'Sem permissão') ? 'sem_permissao_etapa' : 'operacao_erro';

            return ['ok' => false, 'message' => $e->getMessage(), 'code' => $code];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $id = (int) ($aberto['id'] ?? 0);
        $pedido = $this->almoxPedido($id);

        return [
            'ok' => true,
            'message' => 'Carrinho #'.$id.' aberto para o setor '.$setor,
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
        string $modo = 'catalogo',
    ): array {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\InclusaoItemCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível', 'code' => 'modulo_ausente'];
        }
        $recusa = $this->recusarSeAcaoIndisponivel($pedidoId, $usuarioId, 'adicionar_item');
        if ($recusa !== null) {
            return $recusa;
        }
        $user = \App\User::query()->find($usuarioId);
        if (! $user instanceof \App\User) {
            return ['ok' => false, 'message' => 'Usuário não autenticado', 'code' => 'nao_autenticado', 'pedido_id' => $pedidoId];
        }
        $item = trim((string) ($sku ?? '')) !== '' ? (string) $sku : $titulo;
        try {
            $resultado = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\InclusaoItemCarrinho::incluir(
                $user,
                $pedidoId,
                $modo === 'fora_catalogo' ? 'fora_catalogo' : 'catalogo',
                $item,
                max(1, $quantidade),
                $titulo,
                (string) ($sku ?? ''),
            );
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $code = str_contains($msg, 'Sem permissão') ? 'sem_permissao_etapa' : 'operacao_erro';

            return ['ok' => false, 'message' => $msg, 'code' => $code, 'pedido_id' => $pedidoId];
        }

        return [
            'ok' => true,
            'message' => $resultado['mensagem'],
            'pedido_id' => $pedidoId,
            'pedido' => $this->almoxPedido($pedidoId, $user),
        ];
    }

    /** @return array{ok:bool,message:string,pedido_id?:int,code?:string} */
    public function almoxFechar(int $pedidoId, int $usuarioId): array
    {
        if (! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível'];
        }
        $recusa = $this->recusarSeAcaoIndisponivel($pedidoId, $usuarioId, 'fechar');
        if ($recusa !== null) {
            return $recusa;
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
        $recusa = $this->recusarSeAcaoIndisponivel($pedidoId, $usuarioId, 'marcar_separado');
        if ($recusa !== null) {
            return $recusa;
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
        $recusa = $this->recusarSeAcaoIndisponivel($pedidoId, $usuarioId, 'em_transito');
        if ($recusa !== null) {
            return $recusa;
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
                if ($obraId < 1) {
                    throw new \RuntimeException('Empréstimo sem obra vinculada — estoque não foi atualizado.');
                }
                $obraRow = DB::table($tabela)->where('id', $obraId)->lockForUpdate()->first();
                if ($obraRow === null || (string) $obraRow->tipo !== 'acervo') {
                    throw new \RuntimeException('Obra do empréstimo não encontrada no acervo — estoque não foi atualizado.');
                }
                $op = is_string($obraRow->payload ?? null) ? (json_decode((string) $obraRow->payload, true) ?: []) : (array) ($obraRow->payload ?? []);
                $exemplares = max(0, (int) ($op['exemplares'] ?? 0));
                $op['exemplares'] = $exemplares;
                $op['disponiveis'] = max(0, $exemplares - $this->contarEmprestimosAtivosObra($tabela, $obraId));
                DB::table($tabela)->where('id', $obraId)->update([
                    'payload' => json_encode($op, JSON_UNESCAPED_UNICODE),
                ]);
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
        $params = $this->bibliotecaParams($tabela);
        $dias = max(1, min(60, $dias > 0 ? $dias : $params['dias_padrao']));
        $empId = 0;
        try {
            DB::transaction(function () use ($tabela, $obraId, $leitor, $dias, $params, &$empId): void {
                $row = DB::table($tabela)->where('id', $obraId)->lockForUpdate()->first();
                if ($row === null || (string) $row->tipo !== 'acervo') {
                    throw new \RuntimeException('Selecione uma obra do acervo.');
                }
                $doLeitor = [];
                foreach (DB::table($tabela)->where('tipo', 'emprestimo')->get() as $emp) {
                    $ep = is_string($emp->payload ?? null) ? (json_decode((string) $emp->payload, true) ?: []) : (array) ($emp->payload ?? []);
                    if (($ep['leitor'] ?? '') === $leitor) {
                        $doLeitor[] = ['payload' => $ep];
                    }
                }
                if ($params['bloquear_atraso']
                    && class_exists(\iEducar\Packages\BuritiBiblioteca\Services\Emprestimo::class)
                    && \iEducar\Packages\BuritiBiblioteca\Services\Emprestimo::leitorComAtraso($doLeitor)) {
                    throw new \RuntimeException('Leitor com empréstimo em atraso — devolva antes de novo empréstimo (config).');
                }
                $ativosLeitor = count(array_filter($doLeitor, static fn (array $e): bool => empty($e['payload']['devolvido_em'])));
                $p = is_string($row->payload ?? null) ? (json_decode((string) $row->payload, true) ?: []) : (array) ($row->payload ?? []);
                $exemplares = max(0, (int) ($p['exemplares'] ?? 0));
                $emprestados = $this->contarEmprestimosAtivosObra($tabela, $obraId);
                $disponiveis = max(0, $exemplares - $emprestados);
                $pode = class_exists(\iEducar\Packages\BuritiBiblioteca\Services\Emprestimo::class)
                    ? \iEducar\Packages\BuritiBiblioteca\Services\Emprestimo::podeEmprestar($disponiveis, $ativosLeitor, $params['limite_simultaneo'])
                    : $disponiveis > 0;
                if (! $pode) {
                    throw new \RuntimeException(
                        $disponiveis < 1
                            ? 'Sem exemplar disponível para esta obra.'
                            : 'Leitor no limite de '.$params['limite_simultaneo'].' empréstimos.'
                    );
                }
                $p['exemplares'] = $exemplares;
                $p['disponiveis'] = $disponiveis - 1;
                $tituloObra = (string) ($p['titulo'] ?? $row->titulo ?? 'Obra');
                DB::table($tabela)->where('id', $obraId)->update([
                    'payload' => json_encode($p, JSON_UNESCAPED_UNICODE),
                ]);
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

    /**
     * @return array{ok:bool,message:string,code:string,pedido_id:int}|null
     */
    private function recusarSeAcaoIndisponivel(int $pedidoId, int $usuarioId, string $acaoId, ?string $etapa = null): ?array
    {
        if (! class_exists(\App\User::class)
            || ! class_exists(\iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::class)) {
            return ['ok' => false, 'message' => 'Módulo almoxarifado indisponível', 'code' => 'modulo_ausente', 'pedido_id' => $pedidoId];
        }
        $user = \App\User::query()->find($usuarioId);
        if (! $user instanceof \App\User) {
            return ['ok' => false, 'message' => 'Usuário não autenticado', 'code' => 'nao_autenticado', 'pedido_id' => $pedidoId];
        }
        try {
            $pedido = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::obter($pedidoId);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'code' => 'operacao_erro', 'pedido_id' => $pedidoId];
        }
        $acoes = \iEducar\Packages\BuritiAlmoxarifadoEscolar\Services\PedidoCarrinho::acoesPara($user, $pedido['payload']);
        foreach ($acoes as $acao) {
            if ($acao['id'] !== $acaoId) {
                continue;
            }
            if ($etapa !== null && ($acao['etapa'] ?? '') !== $etapa) {
                continue;
            }
            if (! empty($acao['permitido'])) {
                return null;
            }

            return [
                'ok' => false,
                'message' => (string) ($acao['motivo'] ?? 'Sem permissão para esta etapa.'),
                'code' => 'sem_permissao_etapa',
                'pedido_id' => $pedidoId,
            ];
        }

        return [
            'ok' => false,
            'message' => 'Esta ação não é a próxima etapa do pedido.',
            'code' => 'operacao_erro',
            'pedido_id' => $pedidoId,
        ];
    }

    private function contarEmprestimosAtivosObra(string $tabela, int $obraId): int
    {
        if ($obraId < 1) {
            return 0;
        }
        $total = 0;
        foreach (DB::table($tabela)->where('tipo', 'emprestimo')->get() as $r) {
            $p = is_string($r->payload ?? null) ? (json_decode((string) $r->payload, true) ?: []) : (array) ($r->payload ?? []);
            if ((int) ($p['obra_id'] ?? 0) !== $obraId || ! empty($p['devolvido_em'])) {
                continue;
            }
            $total++;
        }

        return $total;
    }

    /** @return array{limite_simultaneo:int,dias_padrao:int,bloquear_atraso:bool} */
    private function bibliotecaParams(string $tabela): array
    {
        $base = [
            'limite_simultaneo' => max(1, (int) config('biblioteca.limite_simultaneo', 3)),
            'dias_padrao' => max(1, (int) config('biblioteca.dias_padrao', 7)),
            'bloquear_atraso' => (bool) config('biblioteca.bloquear_atraso', true),
        ];
        $cfg = DB::table($tabela)->where('tipo', 'config')->orderBy('id')->first();
        if ($cfg === null) {
            return $base;
        }
        $p = is_string($cfg->payload ?? null) ? (json_decode((string) $cfg->payload, true) ?: []) : (array) ($cfg->payload ?? []);

        return [
            'limite_simultaneo' => max(1, (int) ($p['limite_simultaneo'] ?? $base['limite_simultaneo'])),
            'dias_padrao' => max(1, (int) ($p['dias_padrao'] ?? $base['dias_padrao'])),
            'bloquear_atraso' => (bool) ($p['bloquear_atraso'] ?? $base['bloquear_atraso']),
        ];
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

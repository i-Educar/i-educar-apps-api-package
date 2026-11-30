@extends('apps-api::layout')

@section('titulo', 'Governança — Apps da rede')
@section('migalha', 'Governança')
@section('icone-tela', 'fa-shield')
@section('titulo-tela', 'Governar acessos')
@section('lead')
    Bloqueie o município, desative pessoas, revogue tokens e acompanhe o histórico — com linguagem clara para a SME.
@endsection

@section('acoes-topo')
    @if($govOk)
        <span class="badge ok"><i class="fa fa-check"></i> Apps liberados</span>
    @else
        <span class="badge fail"><i class="fa fa-ban"></i> Apps suspensos</span>
    @endif
    <a class="botao claro icone" href="{{ url('/apps-api/configuracao') }}" title="Configuração" aria-label="Configuração"><i aria-hidden="true" class="fa fa-sliders"></i></a>
@endsection

@section('conteudo')

    <div class="hero-status {{ $govOk ? '' : 'suspenso' }}">
        <div class="lado">
            <span class="bolha"><i class="fa {{ $govOk ? 'fa-shield' : 'fa-ban' }}"></i></span>
            <div>
                <h2>{{ $govOk ? 'Município liberado para os apps' : 'Município com apps suspensos' }}</h2>
                <p>
                    @if($govOk)
                        Pessoas com app: {{ $resumo['pessoas_com_app'] ?? 0 }} ·
                        tokens: {{ $resumo['tokens'] }} ·
                        suspensas: {{ $resumo['suspensos'] }}.
                    @else
                        Ninguém autentica nos aplicativos até liberar novamente.
                    @endif
                </p>
            </div>
        </div>
    </div>

    <div class="numeros">
        <article style="--tom: {{ $resumo['apps_on'] ? 'var(--ok)' : 'var(--erro)' }}">
            <span class="kpi-ico"><i class="fa fa-mobile"></i></span>
            <span>Apps habilitados</span>
            <strong>{{ $resumo['apps_on'] ? 'Sim' : 'Não' }}</strong>
        </article>
        <article>
            <span class="kpi-ico"><i class="fa fa-users"></i></span>
            <span>Pessoas com app</span>
            <strong>{{ $resumo['pessoas_com_app'] ?? 0 }}</strong>
        </article>
        <article>
            <span class="kpi-ico"><i class="fa fa-key"></i></span>
            <span>Tokens ativos</span>
            <strong>{{ $resumo['tokens'] }}</strong>
        </article>
        <article style="--tom: {{ ($resumo['suspensos'] ?? 0) > 0 ? 'var(--ambar)' : 'var(--cor)' }}">
            <span class="kpi-ico"><i class="fa fa-user-times"></i></span>
            <span>Usuários suspensos</span>
            <strong>{{ $resumo['suspensos'] }}</strong>
        </article>
        <article>
            <span class="kpi-ico"><i class="fa fa-history"></i></span>
            <span>Eventos</span>
            <strong>{{ $resumo['eventos'] }}</strong>
        </article>
        <article>
            <span class="kpi-ico"><i class="fa fa-clock-o"></i></span>
            <span>TTL token</span>
            <strong>{{ $estado['token_ttl_minutes'] }} min</strong>
        </article>
        <article style="--tom: {{ $estado['enabled'] ? 'var(--ok)' : 'var(--erro)' }}">
            <span class="kpi-ico"><i class="fa fa-power-off"></i></span>
            <span>API master</span>
            <strong>{{ $estado['enabled'] ? 'Ligada' : 'Desligada' }}</strong>
        </article>
    </div>

    @if(!empty($podeBloquearMunicipio))
    <div class="bloco passo">
        <h2><span class="passo-tag">A</span> Município</h2>
        <p class="sub">Mensagem atual mostrada nos apps: <em>{{ $mensagem }}</em></p>
        <div class="form-grid">
            @if($govOk)
                <form method="post" action="{{ url('/apps-api/governanca/bloquear') }}" class="col-wide" style="display:grid;gap:10px;grid-template-columns:1fr auto;align-items:end">
                    @csrf
                    <label>Aviso que as pessoas verão no celular
                        <textarea name="mensagem" rows="2" placeholder="{{ $mensagem }}"></textarea>
                        <small style="font-weight:500;color:var(--suave)">Como um aviso no WhatsApp: texto curto e claro.</small>
                    </label>
                    <button class="botao perigo" type="submit" onclick="return confirm('Bloquear apps no município e revogar todos os tokens?')">
                        <i class="fa fa-ban"></i> Bloquear município
                    </button>
                </form>
            @else
                <form method="post" action="{{ url('/apps-api/governanca/liberar') }}">
                    @csrf
                    <button class="botao" type="submit"><i class="fa fa-unlock"></i> Liberar município</button>
                </form>
            @endif
        </div>
    </div>
    @endif

    <div class="bloco passo" id="quem-usa">
        <h2><span class="passo-tag">B</span> Quem está usando o app agora</h2>
        <p class="sub">
            Lista agregada pelas sessões Sanctum <code>apps-*</code>.
            Use o último uso e o perfil para decidir revogar o token ou desativar a pessoa — sem chutar no escuro.
        </p>
        @if(empty($pessoasComApp))
            <p style="margin:0;color:var(--suave)">Ninguém com token de app ativo no momento.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Pessoa</th>
                    <th>Matrícula</th>
                    <th>Perfis no app</th>
                    <th>Dispositivos</th>
                    <th>Tokens</th>
                    <th>Último uso</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach($pessoasComApp as $p)
                    <tr>
                        <td>
                            <strong>{{ $p['nome'] ?? '—' }}</strong>
                            <div style="color:var(--suave);font-size:.85em">ID {{ $p['usuario_id'] }}</div>
                        </td>
                        <td><code>{{ $p['login'] }}</code></td>
                        <td>
                            @foreach($p['perfis'] as $pf)
                                <span class="badge ok">{{ $pf }}</span>
                            @endforeach
                        </td>
                        <td>
                            @forelse($p['dispositivos'] as $d)
                                <code style="display:block;font-size:.8em">{{ $d }}</code>
                            @empty
                                —
                            @endforelse
                        </td>
                        <td>{{ $p['tokens'] }}</td>
                        <td>{{ $p['ultimo_uso'] ?? 'ainda não usado' }}</td>
                        <td>
                            <form method="post" action="{{ $postSuspender ?? url('/apps-api/governanca/suspender') }}"
                                  onsubmit="return confirm('Desativar {{ $p['login'] }} e derrubar todas as sessões de app?')">
                                @csrf
                                <input type="hidden" name="usuario_ids[]" value="{{ $p['usuario_id'] }}">
                                <input type="hidden" name="motivo" value="Suspenso via painel — uso de app evidenciado">
                                <button class="botao perigo" type="submit" style="padding:4px 8px;font-size:.78rem">
                                    <i class="fa fa-ban"></i> Desativar
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="bloco passo" id="suspender">
        <h2><span class="passo-tag">C</span> Desativar acesso de pessoas</h2>
        <p class="sub">
            Elas saem dos aplicativos e do i-Educar na hora e só voltam após reativação.
            A lista respeita o seu nível (rede, escola ou mesma unidade).
        </p>
        <form method="get" action="{{ url()->current() }}" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px">
            <input type="search" name="q" value="{{ $buscaUsuarios ?? '' }}" placeholder="Buscar por nome, matrícula ou número" style="min-width:220px;flex:1;min-height:36px;padding:6px 8px;border:1px solid var(--linha);border-radius:8px;font:inherit">
            <button class="botao claro" type="submit"><i class="fa fa-search"></i> Filtrar lista</button>
        </form>
        <form class="form-grid" method="post" action="{{ $postSuspender ?? url('/apps-api/governanca/suspender') }}" onsubmit="return confirm('Desativar os usuários selecionados? Eles serão desconectados de todos os aplicativos e do i-Educar.');">
            @csrf
            @if(!empty($redirectAposSuspender ?? null))
                <input type="hidden" name="_redirect" value="{{ $redirectAposSuspender }}">
            @endif
            @include('buriti-ui::select-multi', [
                'campo' => 'usuario_ids[]',
                'rotulo' => 'Usuários a desativar',
                'icone' => 'fa-users',
                'opcoes' => collect($usuariosAtivos ?? [])->map(fn ($u) => [
                    'id' => $u['id'],
                    'nome' => ($u['nome'] ?: '—').' · '.($u['login'] ?? ''),
                    'meta' => trim(($u['nivel_nome'] ?? '').' '.implode(', ', array_slice($u['escolas'] ?? [], 0, 2))),
                ])->all(),
                'selecionados' => [],
                'placeholder' => 'Digite o nome ou a matrícula…',
                'ajuda' => 'Marque uma ou mais pessoas. Digite para filtrar a lista.',
                'tamanho' => 10,
                'obrigatorio' => true,
            ])
            <label class="col-wide">Motivo
                <input type="text" name="motivo" maxlength="255" placeholder="Suspenso pela SME">
            </label>
            <div class="acoes" style="grid-column:1/-1;display:flex;justify-content:flex-end">
                <button class="botao perigo" type="submit" @if(empty($usuariosAtivos)) disabled @endif>
                    <i class="fa fa-ban"></i> Desativar selecionados
                </button>
            </div>
        </form>
    </div>

    <div class="bloco passo">
        <h2><span class="passo-tag">D</span> Tokens / sessões geradas</h2>
        <p class="sub">
            Cada linha é um token Sanctum <code>apps-{perfil}-{aparelho}</code>.
            <strong>Último uso</strong> prova se a pessoa realmente usa o app; revogar só aquela sessão sem desativar o usuário.
        </p>
        @if(empty($tokens))
            <p style="margin:0;color:var(--suave)">Nenhum token Sanctum com prefixo <code>apps-</code>. Faça login no app para aparecer aqui.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>#</th>
                    <th>Pessoa</th>
                    <th>Perfil</th>
                    <th>Aparelho</th>
                    <th>Criado</th>
                    <th>Último uso</th>
                    <th>Expira</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach($tokens as $t)
                    <tr class="{{ $t['expirado'] ? 'off' : '' }}">
                        <td>{{ $t['id'] }}</td>
                        <td>
                            {{ $t['nome'] ?? '—' }}
                            <div style="color:var(--suave);font-size:.85em">{{ $t['login'] }} · ID {{ $t['usuario_id'] }}</div>
                        </td>
                        <td>
                            @if(!empty($t['perfil']))
                                <span class="badge ok">{{ $t['perfil'] }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td><code>{{ $t['dispositivo'] ?? $t['name'] }}</code></td>
                        <td>{{ $t['created_at'] ?? '—' }}</td>
                        <td>
                            @if(!empty($t['last_used_at']))
                                {{ $t['last_used_at'] }}
                            @else
                                <span class="badge fail">nunca usado</span>
                            @endif
                        </td>
                        <td>
                            @if($t['expirado'])
                                <span class="badge fail">Expirado</span>
                            @else
                                {{ $t['expires_at'] ?? 'sem prazo' }}
                            @endif
                        </td>
                        <td>
                            <form method="post" action="{{ url('/apps-api/governanca/tokens/'.$t['id'].'/revogar') }}" onsubmit="return confirm('Revogar este token?')">
                                @csrf
                                <button class="botao claro" type="submit" style="padding:4px 8px;font-size:.78rem" title="Revogar sessão"><i class="fa fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if(!empty($dispositivos))
    <div class="bloco passo">
        <h2><span class="passo-tag">D2</span> Dispositivos com push</h2>
        <p class="sub">Registro opcional de aparelho (FCM). Complementa o token quando o app envia <code>POST /devices</code>.</p>
        <table>
            <thead>
            <tr><th>Pessoa</th><th>Aparelho</th><th>Plataforma</th><th>Perfil</th><th>Visto em</th></tr>
            </thead>
            <tbody>
            @foreach($dispositivos as $d)
                <tr>
                    <td>{{ $d['nome'] ?? '—' }} <small style="color:var(--suave)">{{ $d['login'] ?? ('#'.$d['user_id']) }}</small></td>
                    <td><code>{{ $d['device_name'] }}</code></td>
                    <td>{{ $d['platform'] ?? '—' }}</td>
                    <td>{{ $d['perfil'] ?? '—' }}</td>
                    <td>{{ $d['last_seen_at'] ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <div class="bloco passo">
        <h2><span class="passo-tag">E</span> Pessoas suspensas ou inativas</h2>
        <p class="sub">Reative quando a pessoa puder voltar a usar os apps e o i-Educar.</p>
        @if(empty($suspensos))
            <p style="margin:0;color:var(--suave)">Nenhum usuário inativo encontrado.</p>
        @else
            <table>
                <thead>
                <tr><th>ID</th><th>Login</th><th>Nome</th><th>Motivo</th><th>Suspenso por</th><th>Quando</th><th></th></tr>
                </thead>
                <tbody>
                @foreach($suspensos as $u)
                    <tr>
                        <td>{{ $u['id'] }}</td>
                        <td>{{ $u['login'] }}</td>
                        <td>{{ $u['nome'] ?? '—' }}</td>
                        <td>{{ $u['motivo'] ?? '—' }}</td>
                        <td>{{ $u['suspenso_por'] ?? '—' }}</td>
                        <td>{{ $u['suspenso_em'] ?? $u['atualizado'] ?? '—' }}</td>
                        <td>
                            <form method="post" action="{{ url('/apps-api/governanca/usuarios/'.$u['id'].'/reativar') }}">
                                @csrf
                                @if(!empty($redirectAposSuspender ?? null))
                                    <input type="hidden" name="_redirect" value="{{ $redirectAposSuspender }}">
                                @endif
                                <button class="botao" type="submit" style="padding:4px 8px;font-size:.78rem"><i class="fa fa-unlock"></i> Reativar</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="bloco passo">
        <h2><span class="passo-tag">F</span> Auditoria (histórico de ações)</h2>
        <p class="sub">Bloqueios, suspensões, liberações, revogações de token e mudanças de configuração.</p>
        @if(empty($historico))
            <p style="margin:0;color:var(--suave)">Ainda não há eventos registrados.</p>
        @else
            <table>
                <thead>
                <tr><th>Quando</th><th>Ação</th><th>Ator</th><th>Alvo</th><th>Detalhe</th></tr>
                </thead>
                <tbody>
                @foreach($historico as $h)
                    <tr>
                        <td>{{ $h['created_at'] ?? '—' }}</td>
                        <td><span class="badge {{ str_contains($h['acao'], 'bloquear') || str_contains($h['acao'], 'suspender') || str_contains($h['acao'], 'revogar') ? 'fail' : 'ok' }}">{{ $h['acao'] }}</span></td>
                        <td>{{ $h['ator_login'] ?? '—' }}</td>
                        <td>{{ $h['alvo_login'] ?? '—' }}</td>
                        <td>{{ $h['detalhe'] ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection

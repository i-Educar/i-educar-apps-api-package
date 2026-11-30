@extends('apps-api::layout')

@section('titulo', 'Governança ERP — Apps da rede')
@section('migalha', 'Governança')
@section('icone-tela', 'fa-shield')
@section('titulo-tela', 'Centro de governança')
@section('lead')
    Painel operacional da rede: disponibilidade do município, sessões ativas, pessoas, tokens Sanctum e trilha de auditoria — no padrão de um ERP municipal.
@endsection

@section('acoes-topo')
    @if($govOk)
        <span class="badge ok"><i class="fa fa-check"></i> Operação liberada</span>
    @else
        <span class="badge fail"><i class="fa fa-ban"></i> Operação suspensa</span>
    @endif
    <a class="botao claro icone" href="{{ url('/apps-api/configuracao') }}" title="Configuração" aria-label="Configuração"><i aria-hidden="true" class="fa fa-sliders"></i></a>
    <a class="botao claro icone" href="{{ url('/apps-api/funcoes') }}" title="Funções" aria-label="Funções"><i aria-hidden="true" class="fa fa-sitemap"></i></a>
@endsection

@section('conteudo')
<style>
    .erp-nav {
        position: sticky; top: 0; z-index: 4; display: flex; flex-wrap: wrap; gap: 6px;
        padding: 8px; margin: 0 0 14px; border-radius: 12px;
        background: color-mix(in srgb, #fff 92%, transparent); border: 1px solid var(--linha);
        backdrop-filter: blur(8px); box-shadow: 0 8px 18px rgba(21,34,43,.04);
    }
    .erp-nav a {
        display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px; border-radius: 9px;
        text-decoration: none; color: var(--suave); font-size: .8rem; font-weight: 700;
        border: 1px solid transparent;
    }
    .erp-nav a:hover { background: var(--clara); color: var(--cor); }
    .erp-nav a i { width: 14px; text-align: center; }
    .erp-hero {
        display: grid; grid-template-columns: 1.4fr .9fr; gap: 14px; margin: 0 0 14px;
    }
    @media (max-width: 980px) { .erp-hero { grid-template-columns: 1fr; } }
    .erp-hero .painel {
        border-radius: 16px; padding: 18px 20px; border: 1px solid color-mix(in srgb, var(--cor) 18%, var(--linha));
        background:
            linear-gradient(135deg, color-mix(in srgb, var(--clara) 70%, #fff), #fff 58%),
            radial-gradient(420px 180px at 100% 0%, color-mix(in srgb, var(--destaque) 18%, transparent), transparent 60%);
    }
    .erp-hero .painel.critico {
        border-color: color-mix(in srgb, var(--erro) 35%, var(--linha));
        background: linear-gradient(135deg, #fff5f4, #fff 60%);
    }
    .erp-hero .eyebrow {
        display: inline-flex; align-items: center; gap: 6px; margin: 0 0 8px;
        font-size: .72rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: var(--cor);
    }
    .erp-hero h2 { margin: 0 0 6px; font-size: 1.28rem; letter-spacing: -.02em; }
    .erp-hero p { margin: 0; color: var(--suave); font-size: .9rem; max-width: 42rem; line-height: 1.45; }
    .erp-hero .acoes-rapidas { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
    .erp-side {
        border-radius: 16px; padding: 14px 16px; border: 1px solid var(--linha); background: #fff;
        display: grid; gap: 10px; align-content: start;
    }
    .erp-side .linha {
        display: flex; justify-content: space-between; gap: 10px; align-items: baseline;
        padding: 8px 0; border-bottom: 1px dashed var(--linha); font-size: .86rem;
    }
    .erp-side .linha:last-child { border-bottom: 0; }
    .erp-side .linha span { color: var(--suave); font-weight: 600; }
    .erp-side .linha strong { font-size: .95rem; }
    .erp-kpis {
        display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; margin: 0 0 16px;
    }
    @media (max-width: 1100px) { .erp-kpis { grid-template-columns: repeat(3, 1fr); } }
    @media (max-width: 640px) { .erp-kpis { grid-template-columns: repeat(2, 1fr); } }
    .erp-kpis article {
        --tom: var(--cor);
        background: #fff; border: 1px solid color-mix(in srgb, var(--tom) 20%, var(--linha));
        border-radius: 12px; padding: 10px 12px; min-height: 86px;
    }
    .erp-kpis .kpi-top { display: flex; align-items: center; justify-content: space-between; margin: 0 0 8px; }
    .erp-kpis .kpi-ico {
        width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center;
        background: color-mix(in srgb, var(--tom) 12%, #fff); color: var(--tom); font-size: .85rem;
    }
    .erp-kpis span { display: block; color: var(--suave); font-size: .68rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .erp-kpis strong { font-size: 1.2rem; letter-spacing: -.02em; }
    .erp-workbench { display: grid; grid-template-columns: 1.15fr .85fr; gap: 14px; margin: 0 0 14px; }
    @media (max-width: 980px) { .erp-workbench { grid-template-columns: 1fr; } }
    .erp-panel {
        background: #fff; border: 1px solid var(--linha); border-radius: 14px; overflow: hidden;
        box-shadow: 0 10px 22px rgba(21,34,43,.03);
    }
    .erp-panel > header {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
        padding: 12px 14px; border-bottom: 1px solid var(--linha);
        background: linear-gradient(180deg, color-mix(in srgb, var(--clara) 55%, #fff), #fff);
    }
    .erp-panel > header h2 { margin: 0; font-size: .98rem; display: flex; align-items: center; gap: 8px; }
    .erp-panel > header p { margin: 3px 0 0; color: var(--suave); font-size: .8rem; }
    .erp-panel .corpo { padding: 12px 14px 14px; }
    .erp-tag {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 22px; height: 22px; padding: 0 6px; border-radius: 6px;
        background: var(--clara); color: var(--cor); font-size: .68rem; font-weight: 800;
    }
    .erp-toolbar {
        display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;
        margin: 0 0 10px;
    }
    .erp-toolbar .busca {
        display: flex; gap: 8px; flex: 1; min-width: 220px;
    }
    .erp-toolbar input[type="search"] {
        flex: 1; min-height: 36px; padding: 6px 10px; border: 1px solid var(--linha);
        border-radius: 8px; font: inherit;
    }
    .erp-dense th, .erp-dense td { padding: 7px 8px; font-size: .82rem; }
    .erp-dense th { position: sticky; top: 0; z-index: 1; }
    .erp-scroll { max-height: 420px; overflow: auto; border: 1px solid var(--linha); border-radius: 10px; }
    .erp-meta { color: var(--suave); font-size: .78rem; }
    .erp-inline-form { display: inline; }
</style>

<nav class="erp-nav" aria-label="Seções da governança">
    <a href="#visao"><i class="fa fa-dashboard"></i> Visão geral</a>
    <a href="#municipio"><i class="fa fa-building"></i> Município</a>
    <a href="#quem-usa"><i class="fa fa-mobile"></i> Sessões ativas</a>
    <a href="#suspender"><i class="fa fa-user-times"></i> Pessoas</a>
    <a href="#tokens"><i class="fa fa-key"></i> Tokens</a>
    <a href="#dispositivos"><i class="fa fa-tablet"></i> Dispositivos</a>
    <a href="#suspensos"><i class="fa fa-lock"></i> Suspensos</a>
    <a href="#auditoria"><i class="fa fa-history"></i> Auditoria</a>
</nav>

<section class="erp-hero" id="visao">
    <div class="painel {{ $govOk ? '' : 'critico' }}">
        <div class="eyebrow"><i class="fa fa-shield"></i> SGE-ECO · Governança</div>
        <h2>{{ $govOk ? 'Município liberado para os aplicativos' : 'Município com apps suspensos' }}</h2>
        <p>
            @if($govOk)
                Controle unificado de quem acessa o SGE-ECO: pessoas autenticadas, tokens por perfil/aparelho e eventos de segurança.
                Use as seções abaixo como um ERP — do interruptor municipal até a revogação pontual de sessão.
            @else
                Ninguém autentica nos aplicativos até liberar novamente. Tokens atuais devem ser tratados como inválidos.
            @endif
        </p>
        <div class="acoes-rapidas">
            <a class="botao claro" href="#quem-usa"><i class="fa fa-users"></i> Quem usa agora</a>
            <a class="botao claro" href="#tokens"><i class="fa fa-key"></i> Gerir tokens</a>
            <a class="botao claro" href="#auditoria"><i class="fa fa-list-alt"></i> Auditoria</a>
        </div>
    </div>
    <aside class="erp-side" aria-label="Resumo operacional">
        <div class="linha"><span>Apps habilitados</span><strong>{{ ($resumo['apps_on'] ?? false) ? 'Sim' : 'Não' }}</strong></div>
        <div class="linha"><span>API master</span><strong>{{ ($estado['enabled'] ?? false) ? 'Ligada' : 'Desligada' }}</strong></div>
        <div class="linha"><span>TTL do token</span><strong>{{ $estado['token_ttl_minutes'] ?? '—' }} min</strong></div>
        <div class="linha"><span>Mensagem nos apps</span><strong style="font-size:.8rem;font-weight:600;text-align:right;max-width:58%">{{ \Illuminate\Support\Str::limit($mensagem ?? '—', 48) }}</strong></div>
    </aside>
</section>

<div class="erp-kpis">
    <article style="--tom: {{ ($resumo['apps_on'] ?? false) ? 'var(--ok)' : 'var(--erro)' }}">
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-mobile"></i></span></div>
        <span>Apps</span>
        <strong>{{ ($resumo['apps_on'] ?? false) ? 'ON' : 'OFF' }}</strong>
    </article>
    <article>
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-users"></i></span></div>
        <span>Pessoas c/ app</span>
        <strong>{{ $resumo['pessoas_com_app'] ?? 0 }}</strong>
    </article>
    <article>
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-key"></i></span></div>
        <span>Tokens</span>
        <strong>{{ $resumo['tokens'] ?? 0 }}</strong>
    </article>
    <article style="--tom: {{ ($resumo['suspensos'] ?? 0) > 0 ? 'var(--ambar)' : 'var(--cor)' }}">
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-user-times"></i></span></div>
        <span>Suspensos</span>
        <strong>{{ $resumo['suspensos'] ?? 0 }}</strong>
    </article>
    <article>
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-history"></i></span></div>
        <span>Eventos</span>
        <strong>{{ $resumo['eventos'] ?? 0 }}</strong>
    </article>
    <article>
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-clock-o"></i></span></div>
        <span>TTL</span>
        <strong>{{ $estado['token_ttl_minutes'] ?? '—' }}</strong>
    </article>
    <article style="--tom: {{ ($estado['enabled'] ?? false) ? 'var(--ok)' : 'var(--erro)' }}">
        <div class="kpi-top"><span class="kpi-ico"><i class="fa fa-power-off"></i></span></div>
        <span>API</span>
        <strong>{{ ($estado['enabled'] ?? false) ? 'ON' : 'OFF' }}</strong>
    </article>
</div>

@if(!empty($podeBloquearMunicipio))
<section class="erp-panel" id="municipio">
    <header>
        <div>
            <h2><span class="erp-tag">A</span> Interruptor municipal</h2>
            <p>Bloqueia ou libera autenticação de todos os apps da rede. Mensagem atual: <em>{{ $mensagem }}</em></p>
        </div>
    </header>
    <div class="corpo">
        <div class="form-grid">
            @if($govOk)
                <form method="post" action="{{ url('/apps-api/governanca/bloquear') }}" class="col-wide" style="display:grid;gap:10px;grid-template-columns:1fr auto;align-items:end">
                    @csrf
                    <label>Aviso exibido no celular
                        <textarea name="mensagem" rows="2" placeholder="{{ $mensagem }}"></textarea>
                        <small style="font-weight:500;color:var(--suave)">Texto curto e claro — aparece na tela de status do app.</small>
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
</section>
@endif

<div class="erp-workbench">
    <section class="erp-panel" id="quem-usa">
        <header>
            <div>
                <h2><span class="erp-tag">B</span> Sessões ativas no app</h2>
                <p>Agregado por pessoa a partir de tokens Sanctum <code>apps-*</code>. Desative quem não deveria estar online.</p>
            </div>
            <span class="badge ok">{{ count($pessoasComApp ?? []) }} online</span>
        </header>
        <div class="corpo">
            @if(empty($pessoasComApp))
                <p style="margin:0;color:var(--suave)">Ninguém com token de app ativo no momento.</p>
            @else
                <div class="erp-scroll">
                    <table class="erp-dense">
                        <thead>
                        <tr>
                            <th>Pessoa</th>
                            <th>Perfis</th>
                            <th>Disp.</th>
                            <th>Uso</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($pessoasComApp as $p)
                            <tr>
                                <td>
                                    <strong>{{ $p['nome'] ?? '—' }}</strong>
                                    <div class="erp-meta"><code>{{ $p['login'] }}</code> · ID {{ $p['usuario_id'] }} · {{ $p['tokens'] }} token(s)</div>
                                </td>
                                <td>
                                    @foreach($p['perfis'] as $pf)
                                        <span class="badge ok">{{ $pf }}</span>
                                    @endforeach
                                </td>
                                <td>
                                    @forelse($p['dispositivos'] as $d)
                                        <code style="display:block;font-size:.75em">{{ $d }}</code>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                                <td>{{ $p['ultimo_uso'] ?? 'ainda não usado' }}</td>
                                <td>
                                    <form class="erp-inline-form" method="post" action="{{ $postSuspender ?? url('/apps-api/governanca/suspender') }}"
                                          onsubmit="return confirm('Desativar {{ $p['login'] }} e derrubar todas as sessões de app?')">
                                        @csrf
                                        <input type="hidden" name="usuario_ids[]" value="{{ $p['usuario_id'] }}">
                                        <input type="hidden" name="motivo" value="Suspenso via painel — uso de app evidenciado">
                                        <button class="botao perigo" type="submit" style="padding:4px 8px;font-size:.75rem">
                                            <i class="fa fa-ban"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    <section class="erp-panel" id="suspender">
        <header>
            <div>
                <h2><span class="erp-tag">C</span> Desativar pessoas</h2>
                <p>Remove acesso aos apps e ao i-Educar. Escopo conforme seu nível (rede/escola).</p>
            </div>
        </header>
        <div class="corpo">
            <form method="get" action="{{ url()->current() }}" class="erp-toolbar">
                <div class="busca">
                    <input type="search" name="q" value="{{ $buscaUsuarios ?? '' }}" placeholder="Buscar nome, matrícula ou número">
                    <button class="botao claro" type="submit"><i class="fa fa-search"></i> Filtrar</button>
                </div>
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
                    'ajuda' => 'Marque uma ou mais pessoas.',
                    'tamanho' => 8,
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
    </section>
</div>

<section class="erp-panel" id="tokens">
    <header>
        <div>
            <h2><span class="erp-tag">D</span> Tokens / sessões geradas</h2>
            <p>Cada linha é um token Sanctum <code>apps-{perfil}-{aparelho}</code>. Revogue só a sessão, sem desativar a pessoa.</p>
        </div>
        <span class="badge {{ empty($tokens) ? 'warn' : 'ok' }}">{{ count($tokens ?? []) }} registros</span>
    </header>
    <div class="corpo">
        @if(empty($tokens))
            <p style="margin:0;color:var(--suave)">Nenhum token Sanctum com prefixo <code>apps-</code>. Faça login no app para aparecer aqui.</p>
        @else
            <div class="erp-scroll">
                <table class="erp-dense">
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
                        <tr class="{{ !empty($t['expirado']) ? 'off' : '' }}">
                            <td>{{ $t['id'] }}</td>
                            <td>
                                {{ $t['nome'] ?? '—' }}
                                <div class="erp-meta">{{ $t['login'] }} · ID {{ $t['usuario_id'] }}</div>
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
                                @if(!empty($t['expirado']))
                                    <span class="badge fail">Expirado</span>
                                @else
                                    {{ $t['expires_at'] ?? 'sem prazo' }}
                                @endif
                            </td>
                            <td>
                                <form class="erp-inline-form" method="post" action="{{ url('/apps-api/governanca/tokens/'.$t['id'].'/revogar') }}" onsubmit="return confirm('Revogar este token?')">
                                    @csrf
                                    <button class="botao claro" type="submit" style="padding:4px 8px;font-size:.75rem" title="Revogar sessão"><i class="fa fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>

@if(!empty($dispositivos))
<section class="erp-panel" id="dispositivos">
    <header>
        <div>
            <h2><span class="erp-tag">D2</span> Dispositivos com push</h2>
            <p>Registro opcional de aparelho (FCM) via <code>POST /devices</code>.</p>
        </div>
    </header>
    <div class="corpo">
        <div class="erp-scroll">
            <table class="erp-dense">
                <thead>
                <tr><th>Pessoa</th><th>Aparelho</th><th>Plataforma</th><th>Perfil</th><th>Visto em</th></tr>
                </thead>
                <tbody>
                @foreach($dispositivos as $d)
                    <tr>
                        <td>{{ $d['nome'] ?? '—' }} <span class="erp-meta">{{ $d['login'] ?? ('#'.$d['user_id']) }}</span></td>
                        <td><code>{{ $d['device_name'] }}</code></td>
                        <td>{{ $d['platform'] ?? '—' }}</td>
                        <td>{{ $d['perfil'] ?? '—' }}</td>
                        <td>{{ $d['last_seen_at'] ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
@endif

<section class="erp-panel" id="suspensos">
    <header>
        <div>
            <h2><span class="erp-tag">E</span> Pessoas suspensas ou inativas</h2>
            <p>Reative quando a pessoa puder voltar a usar os apps e o i-Educar.</p>
        </div>
        <span class="badge {{ empty($suspensos) ? 'ok' : 'warn' }}">{{ count($suspensos ?? []) }}</span>
    </header>
    <div class="corpo">
        @if(empty($suspensos))
            <p style="margin:0;color:var(--suave)">Nenhum usuário inativo encontrado.</p>
        @else
            <div class="erp-scroll">
                <table class="erp-dense">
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
                                <form class="erp-inline-form" method="post" action="{{ url('/apps-api/governanca/usuarios/'.$u['id'].'/reativar') }}">
                                    @csrf
                                    @if(!empty($redirectAposSuspender ?? null))
                                        <input type="hidden" name="_redirect" value="{{ $redirectAposSuspender }}">
                                    @endif
                                    <button class="botao" type="submit" style="padding:4px 8px;font-size:.75rem"><i class="fa fa-unlock"></i> Reativar</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>

<section class="erp-panel" id="auditoria">
    <header>
        <div>
            <h2><span class="erp-tag">F</span> Auditoria</h2>
            <p>Bloqueios, suspensões, liberações, revogações de token e mudanças de configuração.</p>
        </div>
    </header>
    <div class="corpo">
        @if(empty($historico))
            <p style="margin:0;color:var(--suave)">Ainda não há eventos registrados.</p>
        @else
            <div class="erp-scroll">
                <table class="erp-dense">
                    <thead>
                    <tr><th>Quando</th><th>Ação</th><th>Ator</th><th>Alvo</th><th>Detalhe</th></tr>
                    </thead>
                    <tbody>
                    @foreach($historico as $h)
                        <tr>
                            <td>{{ $h['created_at'] ?? '—' }}</td>
                            <td><span class="badge {{ str_contains($h['acao'] ?? '', 'bloquear') || str_contains($h['acao'] ?? '', 'suspender') || str_contains($h['acao'] ?? '', 'revogar') ? 'fail' : 'ok' }}">{{ $h['acao'] }}</span></td>
                            <td>{{ $h['ator_login'] ?? '—' }}</td>
                            <td>{{ $h['alvo_login'] ?? '—' }}</td>
                            <td>{{ $h['detalhe'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
@endsection

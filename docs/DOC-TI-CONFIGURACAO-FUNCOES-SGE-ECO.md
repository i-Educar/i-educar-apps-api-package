# Documentação TI — Configuração, Funções e rotas do SGE - ECO

> Pacote: `buriti/i-educar-apps-api-package`  
> App mobile: **SGE - ECO** (`apps/ieducar-mobile`)  
> Base API: `/api/apps/v1`  
> Painéis web: `/apps-api/configuracao` · `/apps-api/funcoes` · `/apps-api/governanca`

Este documento descreve **o que é usado**, **para que serve cada tela de TI** e **o que falta ou já basta** para um app completo e bem estruturado.

---

## 1. Papel de cada tela web (equipe de TI)

| URL | Quem acessa | Para quê |
|-----|-------------|----------|
| `/apps-api/configuracao` | Admin SME (`ExigeAdminApps`) | **Controle**: ligar/desligar a Apps API, exigir login, TTL do token Sanctum, mensagem de suspensão e **features** (perfis e funções granulares). |
| `/apps-api/funcoes` | Admin SME | **Qualificação**: inventário do contrato real (método, path, auth, escopo, PII, feature, status Disponível/Indisponível). Filtrar por grupo ou só indisponíveis. |
| `/apps-api/governanca` | Admin / institucional / escolar (`ExigeGovernancaApps`) | **Operação ERP**: KPIs, interruptor municipal, sessões ativas, pessoas, tokens, dispositivos, suspensos e auditoria. |

Fluxo recomendado de TI:

1. **Configuração** — habilitar API + perfis do piloto (ex.: só `familia` + `professor`).  
2. **Funções** — conferir se as rotas do piloto estão *Disponíveis* e as demais *Indisponíveis* (esperado).  
3. Instalar **SGE - ECO**, apontar URL, logar com usuário de teste.  
4. **Governança** — validar token `apps-{perfil}-…`, último uso e auditoria.

---

## 2. Controles da Configuração (o que cada campo faz)

| Controle | Efeito no SGE - ECO |
|----------|---------------------|
| **Ligar a Apps API** | `false` → login e rotas de domínio em **503**. App ainda lê `GET /auth/status` e OpenAPI. |
| **Exigir token (Bearer)** | Produção: sempre **ligado**. Desligar só em homologação controlada. |
| **TTL do token (min)** | Tempo de sessão no celular. Sugestão: 7–30 dias (`10080`–`43200`). |
| **Mensagem de suspensão** | Texto exibido quando município/apps estão bloqueados. |
| **Features por perfil/função** | Desliga fatias do contrato sem derrubar a API inteira (ex.: só `familia.transporte`). |

Features de perfil (`familia`, `professor`, `equipe`, `admin`) são **pai**: desligar o pai desliga os filhos automaticamente.

---

## 3. Inventário de rotas × uso no SGE - ECO

Legenda de maturidade no app:

- **UI dedicada** — tela/fluxo próprio  
- **Hub módulo** — abre via grade “Módulos” (GET → sheet / ação)  
- **Infra** — login, sessão, push  
- **API pronta / UI parcial** — rota existe; UX ainda genérica ou stub de domínio

### 3.1 Auth e meta (todos os perfis)

| Método | Path | Feature | Uso no SGE - ECO |
|--------|------|---------|------------------|
| GET | `/auth/status` | — (público) | Onboarding / status município |
| POST | `/auth/login` | — | Login (perfil automático) |
| POST | `/auth/logout` | — | Sair |
| POST | `/auth/logout-all` | — | (API; app usa logout simples) |
| POST | `/auth/trocar-perfil` | — | Hub ⇄ Admin ↔ Equipe (e demais elegíveis) |
| GET | `/auth/me` | — | Contexto / perfis elegíveis |
| GET | `/catalogo` | — | Hub admin (consulta contrato) |
| GET | `/openapi.yaml` | — (público) | Integração / docs |
| GET | `/exportacao/formatos` | `exportacao` | Hub módulo |
| GET | `/diario/status` | `diario` | Hub módulo (saúde i-Diário) |
| POST | `/devices` | `devices` | Registro aparelho após login |

### 3.2 Família

| Método | Path | Feature | Uso no SGE - ECO |
|--------|------|---------|------------------|
| GET | `/familia/filhos` | `familia.filhos` | **UI dedicada** (Início) |
| GET | `/familia/filhos/{aluno}/frequencia` | `familia.frequencia` | Detalhe do aluno |
| GET | `/familia/filhos/{aluno}/notas` | `familia.notas` | Detalhe do aluno |
| GET | `/familia/filhos/{aluno}/faltas-excesso` | `familia.faltas_excesso` | Detalhe / alerta |
| GET | `/familia/reunioes` | `familia.reunioes` | **UI dedicada** (Início) |
| POST | `/familia/reunioes/{id}/confirmar` | `familia.reunioes` | RSVP na home (Confirmar) |
| GET | `/familia/cardapio` | `familia.cardapio` | Hub módulo |
| GET | `/familia/fila` | `familia.fila` | Hub módulo |
| GET | `/familia/transporte` | `familia.transporte` | Hub módulo |
| GET | `/familia/atendimentos` | `familia.atendimentos` | Hub módulo |
| GET | `/familia/biblioteca` | `familia.biblioteca` | Hub módulo |
| GET | `/familia/uniforme` | `familia.uniforme` | Hub módulo |
| GET/POST | `/familia/busca-ativa/...` | `familia.busca_ativa` | Hub módulo |

### 3.3 Professor

| Método | Path | Feature | Uso no SGE - ECO |
|--------|------|---------|------------------|
| GET | `/professor/turmas` | `professor.turmas` | **UI dedicada** |
| POST | `/professor/chamada` | `professor.lancamentos` | Operações da turma |
| POST | `/professor/notas` | `professor.lancamentos` | Operações da turma |
| POST | `/professor/sync` | `professor.lancamentos` | Sync offline (API) |
| GET/POST | `/professor/conteudos` | `professor.conteudos` | **UI dedicada** (aba) |
| POST | `/professor/conteudos/{id}` | `professor.conteudos` | Editar (toque no item) |
| POST | `/professor/conteudos/{id}/excluir` | `professor.conteudos` | Excluir |
| GET | `/professor/horario` | `professor.horario` | Hub módulo |
| GET | `/professor/eventos` | `professor.eventos` | Hub módulo |
| GET | `/professor/historico-funcional` | `professor.historico` | Hub módulo |

### 3.4 Equipe

| Método | Path | Feature | Uso no SGE - ECO |
|--------|------|---------|------------------|
| GET | `/equipe/painel` | `equipe` | **UI dedicada** (Operação) |
| GET | `/equipe/almox/pedidos` | `equipe.almox` | **UI dedicada** + hub |
| GET | `/equipe/almox/pedidos/{id}` | `equipe.almox` | Hub / detalhe |
| GET | `/equipe/almox/pedidos/{id}/qr` | `equipe.almox` | Hub |
| GET | `/equipe/almox/pedidos/{id}/etiquetas` | `equipe.almox` | Hub |
| POST | `/equipe/almox/confirmar` | `equipe.almox` | **UI** QR |
| POST | `/equipe/almox/pedidos/{id}/assinar` | `equipe.almox` | Detalhe do pedido |
| POST | `/equipe/almox/pedidos/{id}/fechar` | `equipe.almox` | Detalhe — fechar/solicitar |
| POST | `/equipe/almox/pedidos/{id}/separado` | `equipe.almox` | Detalhe — marcar separado |
| POST | `/equipe/almox/pedidos/{id}/em-transito` | `equipe.almox` | Detalhe — em trânsito |
| GET | `/equipe/almox/saldos` | `equipe.almox` | Hub |
| GET | `/equipe/biblioteca/emprestimos` | `equipe.biblioteca` | **UI** + hub |
| POST | `/equipe/biblioteca/emprestimos` | `equipe.biblioteca` | Emprestar obra |
| POST | `/equipe/biblioteca/emprestimos/{id}/devolver` | `equipe.biblioteca` | Devolver |
| GET | `/equipe/contratacoes/processos` | `equipe.contratacoes` | Hub |

### 3.5 Admin (SME no app)

| Método | Path | Feature | Uso no SGE - ECO |
|--------|------|---------|------------------|
| GET | `/admin/governanca` | `admin` | Aba Status |
| GET | `/admin/sessoes` | `admin` | Aba Sessões (pessoas/tokens) |
| GET | `/admin/auditoria` | `admin` | Aba Auditoria |
| POST | `/admin/tokens/{id}/revogar` | `admin` | Sessões |
| POST | `/admin/usuarios/{id}/suspender` | `admin` | Sessões / módulos |
| POST | `/admin/usuarios/{id}/reativar` | `admin` | Módulos |
| POST | `/admin/municipio/bloquear` | `admin` | Módulos |
| POST | `/admin/municipio/liberar` | `admin` | Módulos |

---

## 4. Estrutura do app completa? Avaliação objetiva

### Já suficiente para um app bem estruturado

- Autenticação Sanctum + perfil automático + troca de perfil  
- Shells por perfil (família / professor / equipe / admin)  
- Hub de módulos alinhado ao catálogo (sem path inventado)  
- Governança web + espelho no app admin (sessões/auditoria)  
- Feature flags granulares na Configuração para piloto e corte de risco  
- Tela Funções para **qualificar** o que está ligado

### Lacunas úteis (próximas ondas — não bloqueiam piloto)

| Área | Situação | Necessidade |
|------|----------|-------------|
| Telas família (cardápio, fila, etc.) | Hub genérico (JSON) | Telas dedicadas quando o domínio estiver maduro |
| Equipe ACT | Processos só no hub | UI operacional se a SME priorizar |
| Push FCM real | `POST /devices` com token debug | Firebase + notificações |
| Offline professor | `POST /sync` na API | Fila local + reconciliação na UI |
| Logout-all | API existe | Botão “sair de todos os aparelhos” (Governança já revoga) |
| Deep links | Não | Opcional (`sgeeco://…`) |

**Veredito:** o **contrato de rotas está adequado** (sem excesso fantasma). O app já cobre o núcleo operacional por perfil; o que falta é **profundidade de UX** em módulos secundários e push/offline — não novas rotas “para parecer completo”.

---

## 5. Checklist de qualificação TI (piloto)

Use junto com `/apps-api/funcoes` e `/apps-api/governanca`.

1. [ ] Menu **APP e Governança** visível para o usuário admin  
2. [ ] Configuração: API **ligada**, require_login **ligado**, TTL definido  
3. [ ] Features do piloto marcadas; demais desligadas (impactos listados no painel)  
4. [ ] Funções: filtrar “Só indisponíveis” e validar que batem com o desligado  
5. [ ] SGE - ECO: onboarding com URL correta; `auth/status` = apps habilitados  
6. [ ] Login família → Início com filhos/reuniões (ou empty state coerente)  
7. [ ] Login professor → turmas / conteúdos  
8. [ ] Login admin → Status + Sessões; trocar para Equipe via hub ⇄  
9. [ ] Governança web: token `apps-…` aparece após login; revogar força novo login  
10. [ ] Suspender usuário de teste: app perde acesso; reativar restaura  

---

## 6. Onde está o código

| Artefato | Caminho |
|----------|---------|
| Rotas API | `packages/.../routes/api.php` |
| Rotas web TI | `packages/.../routes/web.php` |
| Catálogo = verdade | `src/Support/AppsApiCatalogo.php` |
| Features / impacto | `src/Services/AppsConfigService.php` (`FEATURES_META`) |
| Views Config / Funções / Governança | `resources/views/config.blade.php`, `funcoes.blade.php`, `governanca.blade.php` |
| Menus app | `apps/ieducar-mobile/lib/core/profile_modules.dart` |
| Nome do app | `apps/ieducar-mobile/lib/core/brand.dart` → **SGE - ECO** |

Regra de ouro: **catálogo = rotas reais**. Se não está em `AppsApiCatalogo` / `routes/api.php`, o app não deve inventar path.

---

## 7. Resumo executivo para TI

- **Configuração** = botão mestre e fachada de risco (o que a rede pode usar).  
- **Funções** = laudo do contrato (qualificação: o que está realmente disponível agora).  
- **Governança** = quem está logado e o que fazer (revogar / suspender / bloquear).  
- **SGE - ECO** consome esse contrato por perfil; o volume de endpoints está **adequado** ao escopo TR + equipe + admin — completar o produto é sobretudo **UX e dados reais**, não multiplicar rotas.

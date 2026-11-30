# Gaps de permissão / capacidade — Apps API × SGE - ECO

> O app **não inventa** operação: se a API não tem rota (ou só tem GET), o celular não altera aquele domínio.

## Como a permissão funciona hoje

1. **Perfil no token** Sanctum (`familia` | `professor` | `equipe` | `admin`) — um por sessão  
2. **Feature flag SME** em `/apps-api/configuracao` (`FEATURES_META`)  
3. **Escopo de dados** (filho vinculado, turma do professor, assinatura almox, escopo admin ao suspender)  
4. **Usuário ativo** (não suspenso)

Não há ACL fina tipo “pode_devolver_livro” no token — só o perfil + flags + checagens nos services.

---

## O que a API **não** contempla (por isso o app não faz)

### Família
| Operação esperada | Situação |
|-------------------|----------|
| Alterar cadastro / matrícula / endereço | Sem rota — só web |
| Justificar falta, solicitar transferência | Sem rota |
| Inscrever na fila / pré-matrícula | Só `GET /familia/fila` |
| Reservar / renovar livro | Só `GET /familia/biblioteca` |
| Confirmar presença em reunião | Só `GET /familia/reunioes` |
| Abrir atendimento | Só `GET /familia/atendimentos` |
| Busca ativa: criar/resolver processo | Só `POST …/acompanhamento` (retorno familiar) |

### Professor
| Operação | Situação |
|----------|----------|
| Editar / excluir conteúdo publicado | Só `POST` criar + `GET` listar |
| Fechar diário / parecer descritivo | Sem rota Apps API |
| Chamada/notas no legado i-Diário em tempo real | `POST` grava **fila** `apps_api.professor_sync_*`, não UPDATE direto nas tabelas de falta/nota |

### Equipe
| Operação (existe no pacote web) | Apps API |
|---------------------------------|----------|
| Abrir / fechar pedido almox, itens, movimentos | **Não** — só listar + QR confirmar + assinar etapa |
| Emprestar / devolver livro | **Não** — só `GET emprestimos` |
| Avançar etapas ACT / inscrição | **Não** — só `GET processos` |

### Admin
| Operação | Situação |
|----------|----------|
| Criar usuário / resetar senha pelo app | Sem rota |
| ACL por processo i-Educar no mobile | Sem mapa de processos → abilities |
| Revogar token | API tem `POST /admin/tokens/{id}/revogar` (app cobre na aba Sessões) |

---

## Flags na Configuração que **só** ligam/desligam leitura

Ex.: `familia.cardapio`, `familia.transporte`, `familia.fila`, `equipe.biblioteca`, `equipe.contratacoes` — existem como permissão SME de **exibir**, não como permissão de **escrever**, porque a API não tem POST correspondente.

---

## O que **já** está contemplado (app consegue)

- Professor: lançar chamada/notas/conteúdo (nos limites da API)  
- Equipe: confirmar QR + assinar etapa (se `PermissoesAlmoxarifado` permitir)  
- Família: acompanhar busca ativa  
- Admin: suspender/reativar, bloquear município, revogar token  
- Features SME desligam fatias com HTTP 503 (`apps_feature_disabled`)

---

## Conclusão

Sim: há **várias opções de uso/permissão do ecossistema web que a Apps API ainda não expõe**. O app está limitado de propósito ao contrato `/api/apps/v1`. Expandir o app (devolver livro, abrir pedido, justificar falta, etc.) exige **primeiro** novas rotas + regras de escopo no pacote Apps-API; depois as telas no SGE - ECO.

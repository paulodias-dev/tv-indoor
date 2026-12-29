# Product backlog — MVP TV Indoor

Cada item é uma história/entrega verificável, não PR isolado: agrupar por macroentrega do [roadmap](roadmap.md). ID estável BL-[módulo]-[número]. P0 = crítico do MVP; P1 = necessário ao escopo aprovado; ambos obrigatórios para concluir o MVP, salvo decisão registrada. Dependências usam abreviações do mesmo ID (ex.: FUN-01 = BL-FUN-01). Intervalos com "–" incluem todos os itens referidos. Regras abreviadas na mesma família preservam o prefixo (ex.: RN-I01, I02). Critério de aceite é cumulativo com DoD e testes de segurança. Histórias descreveram capacidade e critério; detalhes normativos em RN, propostas/pendências em DEC.

Status: **Pendente**, **Em execução**, **Em revisão** (PR aberto e evidência), **Verificado** (merge e testes aplicáveis aprovados), **Bloqueado** (motivo/gate). Não contar item parcialmente implementado como verificado; registrar evidência em [histórico](historico.md). QA-01–08 são homologação separada de implementação de código.

## ME-01 — Fundação e acesso (11 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-FUN-01 | P0 | — | DEC-002/003 | Inicializar Laravel 13 + MySQL, admin e TV React | Três aplicações instalam em ambiente limpo; lockfiles, .env.example, health e builds; nenhum segredo; docs de execução. | Em revisão — API Laravel 13/lockfile e builds JS executados; MySQL real bloqueado pelo socket do executor |
| BL-FUN-02 | P0 | FUN-01 | RN-I01, I14, DEC-032 | Login/logout e credenciais humanas | Credenciais inválidas retornam genérico; usuário inativo negado; sessão revogável, throttle, endpoints protegidos; ADR de auth. | Em revisão — 22 testes de API cobrem login, logout, sessão stateful, inativo, bearer inválido e rate-control configurado |
| BL-FUN-03 | P0 | FUN-02 | RN-I02 | Recuperar e trocar senha | E-mail enfileirado; token expira e é uso único; senha atual na troca; revogação e testes negativos. | Em revisão — reset de uso único, resposta genérica, fila criptografada e troca com senha atual testados |
| BL-FUN-04 | P0 | FUN-02 | RN-I03 | Perfil e avatar crop | Editar dados próprios; crop com prévia sem distorção, compressão server-side, MIME e acesso; substituição segura. | Em revisão — crop React, reencode JPEG 256, storage privado e substituição testados |
| BL-FUN-05 | P0 | FUN-02 | RN-I04 | 2FA TOTP opcional | QR, confirmação, desafio, códigos recuperação uso único, reautenticar desativação; sem segredo em log. | Em revisão — enrollment, QR, confirmação, desafio por recovery code e descarte de código testados |
| BL-FUN-06 | P0 | FUN-01/02 | RN-I05, I06, I08, I09 | Modelo de papéis, permissões e escopo | Quatro papéis seedados editáveis, negação padrão; tests cross-tenant e escalada por API; admin geral protegido. | Em revisão — matriz de permissões, delegação e bloqueio cross-client cobertos; MySQL/merge pendentes |
| BL-FUN-07 | P0 | FUN-06 | RN-I07, I10 | Atribuição de clientes e horários | Cliente livre/atribuído permite/nega corretamente; janela cruzando meia-noite; mudança vale em sessão aberta. | Em revisão — atribuição livre/restrita, operador inativo e janela semanal/meia-noite testados |
| BL-FUN-08 | P0 | FUN-06 | RN-I11, I15 | Usuários CRUD e ativação | Listar/criar/editar/inativar com auditoria e escopo; não apagar histórico/último admin; setup seguro. | Em revisão — CRUD, soft delete, ativação, revogação de sessões e comando de bootstrap implementados/testados |
| BL-FUN-09 | P0 | FUN-06 | RN-I12, I13, I14 | Auditoria base e configurações seguras | Eventos redigidos e correlacionados; credenciais criptografadas e mascaradas; audit tests; sem log de segredos. | Em revisão — request ID, auditoria, segredo cifrado/mascarado e parâmetros validados; retenção ainda futura |
| BL-FUN-10 | P0 | FUN-02/06 | RN-I06, I08 | Shell, login e rotas de matriz/cliente | Responsivo, estado loading/erro/vazio, menu por ação; API é autoridade; troca do escopo e logout sem dados residuais. | Em revisão — shell React, login, perfil, menu por permissão, estados e busca paginada; E2E de navegador pendente |
| BL-FUN-11 | P0 | FUN-01/06 | DEC-003/023, RN-I15 | Migrations, seeders e contrato OpenAPI | MySQL testado; seeds idempotentes; schemas status e erros alinhados; endpoints versionados e testados. | Em revisão — migration/seed/demo, OpenAPI e rotas versionadas incluídos; MySQL real e validação de schema pendentes |

## ME-02 — Clientes, unidades e identidade (5 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-CLI-01 | P0 | FUN-06/11 | RN-C01, C06 | Cadastro rápido e atribuição | Campos aprovados, logo/endereço opcionais; operador livre/atribuído; filtros e validações. | Em revisão — CRUD de clientes, busca/status, escopo/atribuição herdados da fundação e auditoria; MySQL/merge pendentes |
| BL-CLI-02 | P0 | CLI-01 | RN-C02 | Perfil de faturamento | CPF/CNPJ válido, endereço e e-mail financeiro; bloqueia ativação incompleta; separado de unidades. | Em revisão — normalização/validação CPF-CNPJ, endereço separado e pré-condição de assinatura testados em SQLite |
| BL-CLI-03 | P0 | CLI-01, FIN-02 (inventário TV) | RN-C03, C04, C10 | Unidades, setores, pontos e inventário básico de TVs | Várias unidades, integridade cliente-ponto-TV, cota quando assinatura ativa; não deletar com vínculos sem resolver; UX leve. Pareamento na ME-04. | Em revisão — unidades/pontos/TVs com orientação H/V, integridade cross-client, soft delete e quota ativa; pareamento permanece na ME-04 |
| BL-CLI-04 | P1 | CLI-01, FUN-04 | RN-C05 | Branding global/cliente | Nome, logo, cores, fundo, crop, compressão e prévia; cliente não altera matriz. | Em revisão — branding matriz/cliente, upload privado, crop quadrado/16:9 e reprocessamento Intervention Image implementados; S3/preview E2E pendentes |
| BL-CLI-05 | P0 | CLI-01, FUN-08 | RN-C07, C08, C09 | Ambiente e ciclo cadastral do cliente | Status distintos, equipe própria, desativação revoga acesso, preserva auditoria e finanças. | Em revisão — status cadastral separado da assinatura/conectividade, arquivamento lógico e preservação de auditoria; E2E/merge pendentes |

## ME-02 — Planos e financeiro (9 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-FIN-01 | P0 | CLI-02, FUN-06 | RN-F01, F02 | Planos versionados configuráveis | Criar/duplicar/editar/desativar, preço/cotas/recursos; editar não muda assinatura existente. | Em revisão — CRUD/duplicação/status, versões imutáveis e valores em centavos; nenhum preço comercial seedado |
| BL-FIN-02 | P0 | FIN-01 | RN-F02, F03, F04 | Assinaturas, snapshot e cotas | Ativar só com perfil completo; controle concorrente de cotas; migração explícita com política aprovada. | Em revisão — snapshot de plano, pré-condição de faturamento, entitlement de usuários/TVs e limites no servidor; migração de plano segue DEC-030 pendente |
| BL-FIN-03 | P0 | FIN-02 | RN-F04, F12 | Geração de faturas | Valor exato, vencimento, idempotência, histórico e filtros; ciclo definido antes de produzir cobrança real. | Em revisão — primeira fatura idempotente, centavos/BRL, vencimento e histórico; política completa de múltiplas faturas ainda pendente |
| BL-FIN-04 | P0 | FUN-09 | RN-F05, RN-S02 | Parâmetros Mercado Pago | Sandbox/prod isolados; tokens cifrados, mascarados, teste conexão, sem segredo front/log. | Em revisão — modo e credenciais sandbox/produção no banco cifradas, status sem valor e endpoint de teste; credencial real não configurada |
| BL-FIN-05 | P0 | FIN-03/04 | RN-F06, F11 | Checkout e Pix QR | Link/cartão/Pix do gateway; cliente vê/paga própria fatura mesmo suspenso, sem dados de cartão. | Em revisão — adapters Checkout Pro/Pix, idempotency key e retorno de QR/copia-e-cola implementados; gateway real pendente |
| BL-FIN-06 | P0 | FIN-05 | RN-F07, F12, F14 | Webhook e reconciliação | Assinatura/consulta provedor, moeda/valor/ambiente; duplicados e fora de ordem sem dupla baixa; erro registrado. | Em revisão — HMAC x-signature, consulta autoritativa, conferência valor/moeda/ambiente, evento idempotente e reconciliação testados com fake |
| BL-FIN-07 | P0 | FIN-03 | RN-F08, RN-S01 | Lembretes parametrizados | 5 dias antes, vencimento, aviso intermediário definido, suspensão; links QR quando disponível; fila idempotente. | Em revisão — aviso 5 dias, vencimento e suspensão com notificações idempotentes; dia intermediário configurável e inicializado em 0 |
| BL-FIN-08 | P0 | FIN-06/07 | RN-F09, F10 | Tolerância e suspensão/liberação | 5 dias; painel e checkout continuam; entitlement muda no pagamento confirmado; não revoga outros bloqueios. | Em revisão — grace de 5 dias, suspensão automática e reativação somente por pagamento aprovado; testes de datas/idempotência passaram em SQLite |
| BL-FIN-09 | P1 | FIN-06/08 | RN-F11, F13, F14 | Financeiro matriz/cliente | Listas, filtros, detalhe de fatura, tentativa, vencidos/a vencer e permissões; sem liberar manualmente por retorno browser. | Em revisão — telas Admin para planos, assinaturas e faturas, permissões server-side e liberação exclusiva pelo webhook; E2E de cliente/gateway real pendente |

## ME-03 — Mídias e custos (10 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-MID-01 | P0 | CLI-01, FIN-02 | RN-M01, M02, M04 | Biblioteca e upload privado | Entidade separada de publicidade, quotas 10/200/10 MB e 60s; MIME/duração/escopo e cota concorrente. | Em revisão — API/Admin implementados; cota por plano e S3 real pendentes |
| BL-MID-02 | P0 | MID-01 | RN-M03, M14 | Workers de imagem, vídeo e áudio | Intervention Image, FFmpeg, status/retry, Full HD e metadados; falhas não publicáveis. | Em revisão — imagem e jobs implementados; worker FFmpeg real pendente |
| BL-MID-03 | P0 | MID-02 | RN-M03, M05 | Ledger de objetos S3 e cotas | Bytes por cliente e total incluem derivados/temporários; reconciliar divergência; não liberar antes de delete confirmado. | Em revisão — ledger, resumo e reconciliação implementados; S3 real/concurrency pendentes |
| BL-MID-04 | P1 | MID-03 | RN-M05, M06, M15 | Gestão de ocupação e filtros | Tipo/orientação/tamanho/criação/última reprodução/nunca usada/período; timestamp de medição; sem vazamento. | Em revisão — filtros de escopo/uso e resumo implementados |
| BL-MID-05 | P1 | MID-01, PUB-04 | RN-M07, RN-P13 | Arquivar e restaurar | Alerta vínculos, afeta playlists, preserva binário e custo; restaura só se autorizado. | Em revisão — arquivar/restaurar e invalidação implementados |
| BL-MID-06 | P0 | MID-03, PUB-04/07 | RN-M08, M09, M10 | Exclusão definitiva segura | Aviso vínculos, confirmação/motivo; remove da programação e S3 original/derivados; audit e retry. | Em revisão — exclusão, vínculo e auditoria implementados; falha S3/retry real pendentes |
| BL-MID-07 | P1 | MID-01 | RN-M11, M12 | Download individual | URL temporária, escopo revalidado e log, sem acesso privado cruzado. | Em revisão — URL assinada, autorização e log implementados |
| BL-MID-08 | P1 | MID-07 | RN-M11, M12 | Backup em lote ZIP | Seleção, progresso, manifesto, arquivo seguro, dados completos/erro parcial, expiração e status. | Em revisão — fila/ZIP/manifesto/expiração implementados |
| BL-MID-09 | P1 | MID-06/08 | RN-M13 | Backup conferido e exclusão | Confirmação humana depois do download; não exclui automaticamente; mantém caminho avulso. | Em revisão — confirmação humana implementada; restore físico ainda não homologado |
| BL-MID-10 | P1 | MID-03/06 | RN-M14 | Reconciliação, órfãos e temporários | Dry-run, retenção, versão S3, referências, falhas visíveis; job idempotente e custo monitorado. | Em revisão — dry-run/marcação de objeto ausente implementados; varredura S3 real pendente |

## ME-03 — Publicidades e programação (7 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-PUB-01 | P0 | MID-01, CLI-03 | RN-P01, P02, P03 | Cadastro de publicidade e destinos | Título/categoria/vigência/duração, seleção por unidade/ponto/TV, escopo e dedupe. | Em revisão — CRUD, escopo e destinos implementados |
| BL-PUB-02 | P0 | PUB-01, MID-02 | RN-P04, P05 | Variantes horizontal/vertical e imagem com áudio | Prévia orientação, render em fila, volume; compatibilidade sem crop indevido. | Em revisão — variantes H/V e fila de render implementadas; homologação FFmpeg/TV pendente |
| BL-PUB-03 | P0 | PUB-02 | RN-P06, P07 | Prévia e publicação versionada | Obrigatória para versão, mídias prontas, datas/destinos; rascunho/agendada/ativa/expirada. | Em revisão — prévia, snapshot, estados e vigência implementados |
| BL-PUB-04 | P0 | PUB-03 | RN-P08, P13, P14 | Edição/substituição, pausa, play e ordem | Permissão; invalidar versão e preservar histórico; não reativar expirado/bloqueado. | Em revisão — edição, pause/play, ordem, histórico e auditoria implementados |
| BL-PUB-05 | P0 | PUB-04 | RN-P03, P09 | Seleção e ordenação da programação | Elegibilidade por data/destino/status, determinismo, single/repeated items e atualização. | Em revisão — manifesto filtra vigência/destino e ordena deterministicamente |
| BL-PUB-06 | P0 | PUB-03, FIN-08 | RN-P10, P11 | Fallback institucional global | Matriz edita variantes, sem conteúdo/suspensão só institucional; não expor cobrança. | Em revisão — fallback matricial sem mensagem financeira implementado |
| BL-PUB-07 | P0 | PUB-05/06 | RN-P12, P13 | Manifesto versionado e invalidação | Mudança/exclusão afeta TVs elegíveis, próxima peça válida/fallback; pausa total conforme decisão pendente. | Em revisão — revisão, URL temporária e invalidação implementadas; player ME-04 pendente |

## ME-04 — Player, pareamento e monitoramento (11 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-TV-01 | P0 | FUN-01, CLI-03, FIN-02 | RN-C04, RN-T01 | Completar cadastro TV e orientação operacional | TV única por cliente, cota no servidor, orientação, status, URL curta; navegação por controle. | Em revisão — aprovação cria/associa TV, aplica ponto/orientação, valida cota e expõe monitoramento/player URL; homologação física pendente |
| BL-TV-02 | P0 | TV-01 | RN-T01, T02 | Sessão e tela de pareamento | Código legível/QR, 1 h, uso único, rate limit, segredo de polling; sem credencial humana. | Em revisão — player inicia código de 6 caracteres, polling com segredo separado, expiração configurável em 60 min e rate limit; QR visual ainda é melhoria futura |
| BL-TV-03 | P0 | TV-02, FUN-06 | RN-T03, T04 | Alerta e autorização remota | Confere código, escolhe ponto/cliente, cota; aprovação concorrente único vencedor, cancelar/recusar. | Em revisão — painel lista pendências, aprova/recusa/cancela, confere código, valida cliente/ponto/cota e usa transação com lock |
| BL-TV-04 | P0 | TV-03 | RN-T04, T14 | Token isolado e revogação | Só TV própria, não painel/outro cliente; substituir/reparear, revogar e rotacionar sem vazamento. | Em revisão — credencial opaca separada da sessão humana, hash no servidor, rotação ao aprovar novamente, revogação e limpeza de estado |
| BL-TV-05 | P0 | TV-04, PUB-07 | RN-T05, T07, RN-P09 | Reprodução de playlist | Manifesto/versionamento, imagens/vídeos, auto loop, expiração, ordem e fallback; falhas não param ciclo. | Em revisão — manifesto próprio por TV, URLs assinadas, imagem/vídeo/áudio em loop, orientação, fallback institucional e eventos de falha |
| BL-TV-06 | P0 | TV-05 | RN-T06, T14 | Cache e reconexão | Preload limitado, janela offline aprovada, expiração, reconciliação e limpeza revogada. | Em revisão — preload em Cache Storage com orçamento técnico de 32 MB e revalidação; autorização offline efetiva permanece 0 até decisão DEC-028 |
| BL-TV-07 | P0 | TV-04/05 | RN-T08, T10 | Heartbeat e estado | 60s, offline 180s, nunca conectada/atrasada, estado separado; sem linha por heartbeat. | Em revisão — heartbeat configurável, estado único por TV, online/atrasada/offline/nunca conectada derivados e sem criar linha por sinal |
| BL-TV-08 | P0 | TV-07 | RN-T10, T13 | Monitoramento de TVs | Filtros e drilldown cliente/unidade/ponto, último contato/conteúdo, contratado vs cadastradas/online. | Em revisão — resumo e lista com filtros, drilldown, último contato/conteúdo e contratado/cadastrado/online/offline; BI histórico fica na ME-05 |
| BL-TV-09 | P1 | TV-05/07 | RN-T11, RN-P12 | Comandos remotos | Play/pausa/sync, autorização, versão e ACK ou pendência; suspensão não contornada. | Em revisão — play/pausa/sync com idempotência, expiração, entrega, tentativa e ACK/erro; não libera conteúdo bloqueado |
| BL-TV-10 | P0 | TV-05/07 | RN-T12, RN-B08 | Telemetria e sessões | Dedupe eventos, envio em lote limitado e offline, início/conclusão/falha distinguíveis, sem segredo. | Em revisão — sessões, eventos started/completed/failed, lote máximo 50 e dedupe por TV/event_id; retenção/agregação ficam na ME-05 |
| BL-TV-11 | P0 | TV-05/06 | RN-T09 | Compatibilidade de player | Testes codec, controle, áudio/autoplay, orientação, fullscreen, reinício e falha de rede em simulador/aparelhos. | Em revisão — player TypeScript responsivo, orientação H/V, autoplay com degradação e recuperação de token/rede; matriz de aparelhos reais permanece gate QA-06 |

## ME-05 — BI, auditoria e operação (6 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-BI-01 | P0 | CLI-05, FIN-09, TV-08 | RN-B01, B04, B06 | Dashboard matriz | Últimos 30 dias, filtros e widgets clicáveis com contagens coerentes, real/erro/vazio. | Em revisão — API /dashboard, drilldowns e painel Admin implementados; MySQL/DoD pendentes |
| BL-BI-02 | P0 | BI-01 | RN-B01, B06 | Dashboard cliente | Mesmo contrato com escopo próprio, permissões, sem dados de outros clientes/global. | Em revisão — escopo Access, filtros e drilldowns implementados; MySQL/DoD pendentes |
| BL-BI-03 | P0 | BI-01, FUN-02, TV-08 | RN-B02, B03, B05 | Alertas de inatividade e pareamento | 7 dias sem login separado de TV sem conexão horas/dias; nunca acessou; leitura/resolução dedupe. | Em revisão — detecção, deduplicação, leitura/resolução e UI implementadas; MySQL/DoD pendentes |
| BL-BI-04 | P1 | BI-01, TV-10, MID-04 | RN-B04, B06, B08 | Gráficos e relatórios com drilldown | Clientes/pagamentos/uso TV/ocupação/exibição, agregados e filtros; exportação autorizada. | Em revisão — gráficos, métricas financeiras/TV/storage/playback e drilldowns implementados; exportação e MySQL pendentes |
| BL-BI-05 | P0 | FUN-09, TV-10 | RN-B07, B09, B10 | Consulta de auditoria e retenção | 24 meses/30 dias/90 dias/12 meses; dry-run, retenção excepcional, sem dados fiscais por política genérica. | Em revisão — filtros de auditoria, retenção, dry-run, execução agendada e holds implementados; revisão jurídica/MySQL pendentes |
| BL-BI-06 | P1 | BI-01/02, FIN-09, MID-09 | RN-S01–S04 | Central de parâmetros e UX integrada | Valores editáveis, permissões e auditoria; estados vazios, carregamento, erros, mobile-first e atalhos. | Em revisão — parâmetros existentes alimentam BI/retenção, auditoria e dashboard responsivo integrados; MySQL/DoD pendentes |

## ME-06 — Homologação e produção (8 itens)

| ID | Prioridade | Depende de | Regras/decisões | Entregável | Critério de aceite | Status |
|---|---|---|---|---|---|---|
| BL-QA-01 | P0 | ME-01–05 | RN-I06–I14, RN-M04 | Segurança e isolamento ponta a ponta | IDOR, escalada, segredo, janela, sessão, upload, URLs, SQL, CSRF/CORS, rate limit e teste negativo. | Em revisão — fronteiras, reconciliação financeira estrita, headers, MIME de upload e verificador estático adicionados; PHP/MySQL e runtime completo pendentes |
| BL-QA-02 | P0 | ME-01–05 | RN-C01–C10, RN-F01–F14 | Jornada comercial E2E | Cadastro→plano→fatura MP sandbox→tolerância→pagamento→retomada; eventos duplicados e falha. | Bloqueado — credencial Mercado Pago sandbox e executor PHP/MySQL não disponíveis |
| BL-QA-03 | P0 | ME-03/04 | RN-P01–P14, RN-T01–T14 | Jornada TV E2E | Duas orientações, dois clientes, segmentação, pareamento remoto, loop único, pausa, fallback e cache. | Bloqueado — navegador de homologação, API executável e Smart TVs não disponíveis |
| BL-QA-04 | P0 | ME-03/05 | RN-M01–M15, RN-B07–B10 | Storage, backup e retenção | AWS real autorizado: upload/transcode, exportar ZIP validar checksum, excluir e reconciliar, retenção protegida. | Bloqueado — S3/IAM, workers, ZipArchive e mídia sintética em ambiente QA ainda não disponíveis |
| BL-QA-05 | P0 | ME-01–05 | DEC-016/017/029 | Capacidade, custos e observabilidade | Carga com volume representativo, query plans, filas, cache, egress e S3; metas calibradas sem inventar SLA. | Bloqueado — workload, infraestrutura e metas operacionais ainda não aprovados |
| BL-QA-06 | P0 | TV-11 | RN-T09 | Homologação física Smart TVs | Matriz de modelo/ano/navegador com evidências, áudio, rotação, autoplay, cache e reconexão; limitações publicadas. | Bloqueado — aparelhos físicos e matriz de dispositivos não disponíveis |
| BL-QA-07 | P0 | QA-01–06 | DEC-021/029/030 | Deploy e recuperação | MySQL/backup restaurado, HTTPS, domínio, workers, scheduler, credenciais reais aprovadas, rollback e política jurídica. | Bloqueado — domínio, contas, backup operacional e autorização de deploy pendentes |
| BL-QA-08 | P0 | QA-07 | RN-F05–F14 | Aceite e liberação de produção | Teste sandbox, validação de credentials/provedor em produção autorizada, plano de suporte e checklist assinada; sem cobrança real sem autorização. | Bloqueado — depende de QA-01–07, revisão jurídica e autorização explícita |

## Total
67 itens, incluindo 8 de homologação. Os PRs #5, #6, #7 e #9 foram incorporados na cadeia, mas nenhum item está verificado enquanto não houver revalidação e cumprimento do DoD, especialmente o teste MySQL real e os gates externos. FUN-01–FUN-11, CLI-01–05, FIN-01–09, MID-01–10, PUB-01–07, TV-01–11 e BI-01–06 continuam em revisão; QA-01 está em revisão técnica e QA-02–08 estão bloqueados por dependências externas.


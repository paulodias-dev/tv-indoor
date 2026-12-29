# Roadmap oficial — TV Indoor

Atualizado em 28/12/2026. Não reiniciar o projeto quando mudar a IA ou o programador. Leia [continuidade](continuidade.md), [decisões](decisoes.md), [backlog](backlog.md) e [regras](regras-negocio/README.md). Macroentregas são blocos completos de módulo com dependências, entregáveis e gates; não subdividir em PRs pequenos por rotina. Se houver bloqueio real, deixar claro o que falta e retomar exatamente o mesmo item.

| ME | Módulos e resultado | Itens | Dependência | Situação |
|---|---|---:|---|---|
| 00 | Governança, escopo, estrutura inicial e expansão da documentação | Documental | — | PR #1 incorporado; detalhamento em revisão no novo PR |
| 01 | FUN: fundação executável, identidade, perfil, TOTP, permissões, tenant, auditoria, front base, OpenAPI e testes | 11 | ME-00 | PR em revisão: API/admin/player implementados; gate MySQL real e merge ainda pendentes |
| 02 | CLI e FIN: cadastro, unidades/pontos, inventário básico TV, branding, planos, assinaturas, cobrança e parâmetros | 14 | ME-01 | PR encadeado em revisão; gates externos pendentes |
| 03 | MID e PUB: mídia, processamento, custos, prévia, publicidade, fallback, armazenamento, backup e exclusão | 17 | ME-02 | Pendente |
| 04 | TV: pareamento, token, player, cache, sinais, comandos, monitoramento, telemetria e compatibilidade | 11 | ME-03 | Pendente |
| 05 | BI: dashboard e alertas, relatórios, retenção, operação integrada e UX | 6 | ME-01–04 | Pendente |
| 06 | QA: homologação real de segurança, desempenho, gateway, storage, dispositivos e produção | 8 | ME-01–05 | Pendente |

## ME-00 — preservar contexto
Entrega: escopo confirmado, decisões e pendências, especificação de regras, parâmetros, backlog rastreável, arquitetura e contratos planejados, DoR/DoD, runbook e histórico. PR #1 foi incorporado (SHA 0484b08ad1359cdc2b5f5f0e2b89c6b077947863), só documentação; detalhamento atual deverá ser revisado sem merge automático. Critério: nenhuma aprovação de negócio perdida; distinção entre decidido e a definir.

## ME-01 — fundação completa
- API Laravel 13 e MySQL, migrations e seeders da base, configuração, versionamento e OpenAPI.
- Admin React TS Tailwind e player web TS Vite independentes e com builds; estado de sessão, área de login e navegação inicial por ambiente.
- Login, logout, reset/troca senha, usuário/ perfil/crop, Intervention Image, 2FA TOTP opcional com recuperação.
- Quatro papéis editáveis, permissão por ação, matriz/cliente, atribuição, horário e auditoria; seed com isolamento testável.
- Gate: install reproduzível, lockfiles, suite PHP e JS, MySQL real, isolamento/2FA/revogação, sem segredo. O painel usa sessão stateful conforme DEC-032; refresh JWT não faz parte desta decisão. Não adiantar ME-02 com auth incompleta. Backlog FUN-01 a FUN-11.

## ME-02 — operação comercial/financeira
Cadastro básico e faturamento completo, unidades/pontos, inventário básico de TVs para segmentação futura (pareamento em ME-04), branding matriz/cliente, delegação. Planos e snapshots, assinaturas, cotas, faturas, integração MP sandbox/prod, checkout Pix/cartão, webhook validado, avisos/tolerância e suspensão/liberação. A implementação desta macro está no branch `feat/me02-clientes-financeiro`, encadeada à revisão da ME-01 para não duplicar os commits da fundação. Gate: pagamento sandbox ou configuração declarada bloqueada, testes de idempotência, cota e datas; entitlement pronto para fallback da ME-03/04. DEC-027 e DEC-030 continuam pendentes para produção, pois valores comerciais, chargeback, múltiplas faturas, tributos e migração de plano não foram inventados.
## ME-03 — publicidade e biblioteca
CRUD e upload de mídia AWS, processamento, versões H/V, música em imagem, preview e publish, vigência/destinos/ordenação, estado e fallback. Biblioteca por cliente, bytes e última reprodução, arquivamento, download/ZIP, exclusão definitiva, auditoria e reconciliação. API de manifesto versionada e reutilizável pela ME-04; fontes de última exibição são preenchidas quando player pronto. Gate: fixtures e mídia real autorizada, custo/bytes, exclusão e backup validados; conectividade/TV física depende de ME-04/06.
## ME-04 — player operacional
Cadastro/orientação, pareamento URL/código, notificação e aprovação remota, credencial individual, manifesto, loop, cache limitado, execução/ACK, heartbeat, monitoramento, logs e compatibilidade. Gate: duas empresas, três pontos, suspensão/retorno, falha de rede, cache e autoplay; janela offline tem de estar aprovada antes de habilitar cache autorizado offline. Testes físicos completos em ME-06.
## ME-05 — decisões rápidas e operação
Dashboard BI e cliente, gráficos e widgets acionáveis, filtros 30 dias, alerta 7 dias de login, TV offline e plano mal utilizado, storage e financeiro, auditoria/retenção automatizada, parâmetros e UX de ambos ambientes. Gate: números reconciliados com listas/contratos, filtros e permissões, agregação/retention sem inflar banco, responsividade.
## ME-06 — certificação e ativação
Testes E2E, segurança e carga, custos AWS, MP sandbox, MySQL real, e-mail/filas/workers, Smart TVs físicas (matriz modelo/ano/browser), backup/restore e deploy. Somente com credenciais/autorização real; validação jurídica e manual do operador. Não confundir teste simulado com produção certificada.

## Métrica de evolução
- Código MVP: 59 itens BL (FUN 11 + CLI 5 + FIN 9 + MID 10 + PUB 7 + TV 11 + BI 6). Percentual = itens Verificados / 59 × 100, duas casas decimais; item parcial não conta. Itens têm granularidade de história, não representam horas.
- Homologação: 8 gates QA; percentual separado = gates Verificados / 8 × 100.
- Documentação ME-00: tracked separadamente, sem inflar código. Em revisão não conta como verificado; após merge, atualizar evidência.
- Baseline efetivamente verificada na main após PR #2: 0/59 (0,00%) código e 0/8 homologação. Este PR coloca FUN-01–FUN-11 em revisão, mas nenhum item vira Verificado antes do merge e da validação MySQL exigida pelo DoD. Qualquer incremento precisa de SHA/PR, critérios e comandos no histórico.
- Estado por item em backlog; nunca declarar macro concluída se um item obrigatório ou gate ainda não verificado. Se dependência externa bloqueia, documentar e manter pendência; não inventar porcentagem.
## Próximo passo
Revisar e incorporar o PR da ME-01 e, em seguida, o PR encadeado da ME-02. A ME-02 tem 29 testes/151 asserções em SQLite de teste, 5 testes JS e build Admin aprovados; OpenAPI e route:list foram atualizados. MySQL 8.4 foi inicializado no executor, mas o sandbox bloqueou a abertura do socket UNIX. Após a sequência de merges, executar migrate:fresh --seed e a suíte em MySQL real, testar Mercado Pago sandbox com credencial autorizada, storage/SMTP/filas e só então marcar itens aceitos. A próxima macro funcional, depois desses gates, é a ME-03 de mídia e publicidade.


# Contratos API (planejamento)

Prefixos propostos /api/v1 e /api/v1/player. OpenAPI versionado junto ao código; estes são grupos de contratos, ainda não implementados. Não criar rotas fictícias no frontend como se estivessem disponíveis.

## Convenções
JSON, status HTTP corretos, mensagens pt-BR, códigos de erro estáveis para UI, request/correlation ID, paginação de listas e filtros validados. Erro de validação 422 com campos; 401 não autenticado; 403 sem ação dentro de escopo quando apropriado; 404 sem revelar existência de recursos alheios; 409 conflito de estado/cota; 429 limite. Não retornar stacktrace, credenciais ou URLs privadas sem autorização. Multipart só quando necessário; uploads grandes preferir fluxo autorizado e validação pós-upload. Servidor deriva escopo da sessão e policy; IDs fornecidos pelo cliente não são autorização. Documentar formatos UTC ISO 8601, dinheiro exato BRL, bytes, orientação e status enumerados.

| Grupo | Contratos a detalhar |
|---|---|
| ME-01 Foundation | GET health; login, logout, me, refresh/revogação (depende ADR), recuperação/reset/troca, avatar, TOTP enrollment/verify/recovery/disable; CRUD usuários/papéis/permissões, acesso/horário, logs |
| ME-02 Clientes | CRUD/lista clientes, billing-profile, atribuições, unidades/pontos, branding, inventário de TV básico; filtros e relações |
| ME-02 Financeiro | planos/versionamento, assinatura/migração/cotas, faturas, checkout/Pix, webhook, reconciliação, integração/configuração e lembretes |
| ME-03 Mídias | upload inicial/finalização, status processamento, lista/filtros/uso, archive/restore, delete preview/confirm/status, download, export ZIP/manifesto/progresso/confirm backup |
| ME-03 Publicidade | categorias, CRUD, variantes, preview, publish/reorder/pause/play, destinação, fallback, revisão/invalidação de manifesto |
| ME-04 TV pública | iniciar pareamento, polling com segredo de sessão, cancelamento/expiração; limite de tentativa |
| ME-04 TV painel | listar solicitações, aprovar/recusar, CRUD TV, mover/reparear/revogar, monitoramento, comandos e ACK |
| ME-04 TV autenticada | manifesto/revisão, refresh autorização conforme ADR, heartbeat, eventos playback em lote, comandos/ACK; token de TV só para TV |
| ME-05 BI | dashboard/indicadores por filtro, alertas e drilldown, export, auditoria, retenção e parâmetros |

## Health inicial (contrato planejado usado pelo scaffold admin)
GET /api/v1/health, sem autenticação: HTTP 200 JSON com status igual a ok, apenas liveness, sem dados de infraestrutura; respostas diferentes ou erro de rede são API indisponível. O contrato ainda não tem implementação Laravel. Readiness separado quando necessário.

## Manifesto conceitual
device_id, revision, server_time, orientation, authorization_until, itens autorizados (ad_id, variant_id, duration, start/end, mime, URL temporária, checksum/bytes se aplicável, order), fallback, estado operacional, versão de compatibilidade. Resposta não inclui motivo financeiro, outras TVs, listas de clientes ou dados pessoais. Negociação de versão e expiração de URL distintas da autorização de reprodução. Exemplo não é contrato congelado.

## Testes obrigatórios
Schema/validação e erro; autenticação e revogação; tentativas cruzadas; inputs inválidos; webhooks e comandos duplicados, expiração de convite, corrida de cota e exclusão; paginação/filtros e drilldown; contrato admin/player compatível; sem mocks de provedor declarados como integração real. Swagger/OpenAPI testado com versão da API.

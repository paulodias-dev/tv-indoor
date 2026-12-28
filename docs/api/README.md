# Contratos API — ME-01 implementada em revisão

Prefixos /api/v1 e /api/v1/player. O contrato executável desta entrega está em openapi.yaml. A autenticação humana foi decidida em DEC-032: sessão stateful Laravel/Fortify + cookie CSRF Sanctum, sem JWT no painel. Não confundir esta sessão com a futura credencial individual do player.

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

## Contratos efetivos da ME-01

- GET /api/v1/health: sem autenticação, 200 com status ok, somente liveness.
- POST /api/v1/auth/login, POST /api/v1/auth/logout, POST /api/v1/auth/forgot-password, POST /api/v1/auth/reset-password e POST /api/v1/auth/two-factor-challenge.
- GET/PUT /api/v1/me, PUT /api/v1/me/password, GET/POST /api/v1/me/avatar.
- TOTP Fortify sob /api/v1/auth/user/*, sempre com sessão humana e reautenticação onde exigida.
- CRUD/ativação de usuários, papéis, carteiras de cliente, configurações e auditoria conforme OpenAPI.

As rotas autenticadas exigem cookie de sessão e, em mutações, X-XSRF-TOKEN obtido de GET /sanctum/csrf-cookie. As respostas não incluem senha, hash, segredo TOTP, token de integração ou valor de credencial.

## Manifesto conceitual
device_id, revision, server_time, orientation, authorization_until, itens autorizados (ad_id, variant_id, duration, start/end, mime, URL temporária, checksum/bytes se aplicável, order), fallback, estado operacional, versão de compatibilidade. Resposta não inclui motivo financeiro, outras TVs, listas de clientes ou dados pessoais. Negociação de versão e expiração de URL distintas da autorização de reprodução. Exemplo não é contrato congelado.

## Testes obrigatórios
Schema/validação e erro; autenticação e revogação; tentativas cruzadas; inputs inválidos; webhooks e comandos duplicados, expiração de convite, corrida de cota e exclusão; paginação/filtros e drilldown; contrato admin/player compatível; sem mocks de provedor declarados como integração real. Swagger/OpenAPI testado com versão da API.

## Execução local da API

    cp .env.example .env
    php artisan key:generate
    php artisan migrate --seed
    php artisan indoor:admin admin@example.test
    php artisan serve

Em produção, use MySQL, sessão/filas adequadas, HTTPS, SESSION_SECURE_COOKIE=true, APP_DEBUG=false, e-mail SMTP/SES configurado e storage privado. O .env.example usa MAIL_MAILER=array para não gravar tokens de recuperação em log durante desenvolvimento.


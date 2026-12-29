# Contratos API — ME-01 a ME-04 em revisão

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

## Contratos efetivos da ME-02

- Clientes: `GET/POST /api/v1/clients`, `GET/PUT/DELETE /api/v1/clients/{id}`, `PATCH /status`; a situação cadastral (`prospect`, `active`, `inactive`, `archived`) não substitui estado financeiro nem conectividade.
- Faturamento cadastral: `GET/PUT /clients/{clientId}/billing-profile`; CPF/CNPJ é normalizado e validado no servidor. Perfil completo é pré-condição para assinatura ativa/cobrança e permanece separado de endereço da unidade.
- Estrutura: `clients/{clientId}/units`, `clients/{clientId}/points` e `clients/{clientId}/tv-devices`, com CRUD/status, validação de pertencimento ao mesmo cliente, orientação horizontal/vertical e exclusão protegida quando há dependências. Pareamento e credencial da TV continuam reservados à ME-04.
- Branding: identidade matriz e cliente, cores hexadecimais e uploads privados em `branding/*/assets`; o servidor reprocessa logo quadrada e fundo 16:9 com Intervention Image. O cliente não pode alterar a matriz por escopo.
- Planos: `GET/POST /plans`, `PUT /plans/{id}` gera nova versão, `POST /plans/{id}/duplicate` e `PATCH /status`. Preço é inteiro em centavos; nenhum valor comercial é seedado. Alterar plano não altera snapshots já contratados.
- Assinaturas/faturas: `GET /subscriptions`, `POST /clients/{clientId}/subscriptions`, `PATCH /subscriptions/{id}/status`, `GET /invoices`, `GET /invoices/{id}`, `POST /invoices/{id}/checkout` e `/pix`. A primeira fatura é idempotente; retorno do navegador nunca libera serviço.
- Gateway: `POST /settings/mercadopago/test` usa o modo selecionado ou informado. Sandbox/produção possuem credenciais e webhook secret separados e cifrados; o endpoint não devolve segredo.
- Webhook público: `POST /api/v1/webhooks/mercadopago` exige `x-signature`/`x-request-id`, calcula o manifesto `id:<data.id>;request-id:<x-request-id>;ts:<ts>;`, consulta o pagamento no provedor e só então reconcilia valor, moeda, ambiente e referência da fatura. Evento repetido é reconhecido sem segunda baixa.

### Estados financeiros e processamento

O scheduler executa `php artisan billing:process` por hora. A rotina envia no máximo uma notificação por fatura/regra, processa aviso configurável, vencimento, tolerância e suspensão, e enfileira e-mail sem revelar inadimplência publicamente. O padrão inicial é aviso cinco dias antes e tolerância de cinco dias; o aviso intermediário inicia desativado (`0`) porque a quantidade exata não foi aprovada. O pagamento aprovado pelo webhook marca a fatura como paga e reativa a assinatura quando não há outro bloqueio.

## Manifesto conceitual
device_id, revision, server_time, orientation, authorization_until, itens autorizados (ad_id, variant_id, duration, start/end, mime, URL temporária, checksum/bytes se aplicável, order), fallback, estado operacional, versão de compatibilidade. Resposta não inclui motivo financeiro, outras TVs, listas de clientes ou dados pessoais. Negociação de versão e expiração de URL distintas da autorização de reprodução. Exemplo não é contrato congelado.

## Contratos efetivos da ME-03

- Mídia: `GET /media`, `GET /media/summary`, `POST /media` multipart, `GET /media/{id}`, `POST /media/{id}/archive`, `POST /media/{id}/restore`, `DELETE /media/{id}` e `GET /media/{id}/download`. O upload deriva o tipo por MIME, grava original em filesystem privado, processa imagem no serviço e enfileira vídeo/áudio; mídia `failed`, `processing` ou `archived` não é publicável.
- Ocupação: `summary` soma somente objetos ativos do ledger visível e informa `measured_at`; filtros da biblioteca incluem cliente autorizado, tipo, orientação, status, nunca usada e não utilizada por meses. A publicação não é prova de reprodução; `last_played_at` será preenchido pelo player na ME-04.
- Backup: `POST /media-exports` recebe IDs autorizados e cria ZIP privado com manifesto; `GET /media-exports/{id}` consulta estado; `POST /confirm-backup` registra conferência humana; `GET /download` usa assinatura temporária e expira. O sistema não exclui mídia automaticamente após download ou confirmação.
- Publicidade: `GET/POST /advertisements`, `GET/PUT /advertisements/{id}`, `/variants`, `/targets`, `/preview`, `/publish`, `PATCH /status` e `PATCH /order`. Duração inicial máxima de 60 segundos, datas UTC com timezone explícito, variantes horizontal/vertical, áudio opcional, destinos por unidade/ponto/TV do mesmo cliente e fallback matricial sem mensagem de inadimplência.
- Manifesto: `GET /clients/{clientId}/content-manifest` retorna `revision`, horário do servidor, orientação, autorização temporal, itens elegíveis, URLs temporárias, fallback e estado operacional. É contrato de prévia/integração intermediária da ME-03; a credencial e o endpoint próprio do aparelho serão fechados na ME-04.

Todas as mutações de mídia/publicidade passam por sessão humana, CSRF e permissão server-side. Respostas não retornam chaves S3, segredos, caminhos locais ou dados de outro cliente.

## Contratos efetivos da ME-04

O painel continua usando sessão stateful Laravel/Fortify e CSRF. O player não recebe essa sessão, não usa usuário/senha humano e não usa JWT: após aprovação remota, recebe uma credencial opaca exclusiva da TV, armazenada como hash no servidor, rotacionável e revogável. A credencial em texto puro só aparece na resposta de aprovação/polling do pareamento e não é registrada em auditoria, log ou manifesto.

- Pareamento público: `POST /api/v1/player/pairings` cria uma solicitação com código curto legível, validade inicial de 60 minutos e segredo de polling separado; `GET /player/pairings/{publicId}?secret=...` consulta somente com o segredo; `POST .../claim` confirma a entrega única da credencial; `POST .../cancel` cancela a solicitação. O código público identifica a tela, mas não autoriza aprovação sozinho.
- Pareamento no painel: `GET /api/v1/tv-pairings` lista pendências do escopo; `POST .../{publicId}/approve` confere o código, valida cliente/ponto, orientação, assinatura/cota e concorrência, cria ou associa a TV e rotaciona a credencial; `POST .../decline` recusa. Aprovação concorrente tem um único vencedor transacional.
- Runtime da TV: `POST /player/sessions`, `POST /player/sessions/end`, `GET /player/manifest`, `POST /player/heartbeat`, `GET /player/commands`, `POST /player/commands/{id}/ack` e `POST /player/playback-events` exigem a credencial opaca de dispositivo. O manifesto é calculado novamente pelo servidor, restringe cliente/ponto/orientação/vigência/estado e não expõe motivo financeiro ou dados de outras TVs.
- Mídia do player: `GET /player/media/{id}/download` usa URL temporária assinada com `device_id` como vínculo de capacidade. O controller revalida TV ativa, credencial não revogada e presença do asset no manifesto atual; o parâmetro não substitui autorização server-side e não é um caminho público permanente.
- Monitoramento: `GET /tv-devices/monitoring` entrega resumo e paginação com filtros; `GET /tv-devices/{id}/monitor` entrega drilldown; `POST .../commands` enfileira play/pausa/sync com idempotência, validade e ACK; `POST .../revoke` revoga a credencial. Estados `online`, `delayed`, `offline` e `never_connected` são derivados do último heartbeat, e autorização/conectividade são dimensões independentes.
- Telemetria: heartbeat atualiza uma linha de estado por TV e não cria um log por requisição. Eventos de playback aceitam lote limitado, deduplicam por `device_id + event_id` e atualizam `last_played_at`; sessões, comandos e eventos detalhados ficam separados para retenção/agregação posterior.
- Cache e offline: o player faz preload limitado localmente para reduzir interrupções, mas a janela de autorização offline efetiva permanece zero até decisão específica de DEC-028. Reconexão revalida manifesto/credencial; revogação ou bloqueio não deve ser contornada pelo cache.

## Testes obrigatórios
Schema/validação e erro; autenticação e revogação; tentativas cruzadas; inputs inválidos; webhooks e comandos duplicados, expiração de convite, corrida de cota e exclusão; paginação/filtros e drilldown; contrato admin/player compatível; sem mocks de provedor declarados como integração real. Swagger/OpenAPI testado com versão da API.

## Execução local da API

    cp .env.example .env
    php artisan key:generate
    php artisan migrate --seed
    php artisan indoor:admin admin@example.test
    php artisan serve

Em produção, use MySQL, sessão/filas adequadas, HTTPS, SESSION_SECURE_COOKIE=true, APP_DEBUG=false, e-mail SMTP/SES configurado e storage privado. O .env.example usa MAIL_MAILER=array para não gravar tokens de recuperação em log durante desenvolvimento.

## Contratos efetivos da ME-05

- GET /api/v1/dashboard entrega período, widgets, séries e top_clients. from/to/client_id/unit_id/point_id são validados; o serviço aplica o escopo da sessão e não confia em IDs do front.
- GET /api/v1/dashboard/drilldowns/{type} abre clients, login_inactive, invoices, tvs, alerts, playback ou storage sob demanda. O detalhamento financeiro, de mídia, playback e TV repete a permissão específica do módulo.
- GET /api/v1/alerts sincroniza e lista alertas deduplicados; PATCH /alerts/{id}/read marca leitura; PATCH /alerts/{id}/resolve resolve manualmente. Fingerprints e contexto não contêm segredo de TV, token de gateway ou payload cru.
- GET /api/v1/retention/runs e POST /api/v1/retention/run expõem histórico e dry-run/aplicação somente a retention.manage. GET/POST/DELETE /api/v1/retention/holds permite proteger uma entidade, sempre com motivo e auditoria.
- POST /api/v1/player/playback-events continua sendo a fonte de eventos detalhados. A agregação diária é executada por bi:aggregate e não muda o contrato do player; repetir o comando não cria linhas duplicadas.

O OpenAPI desta macro é a versão 1.0.0-me05. O contrato segue sem JWT para usuários humanos e sem retorno de credenciais. Exportação BI permanece fora da implementação desta macro até uma decisão específica de formato, escopo e custo.


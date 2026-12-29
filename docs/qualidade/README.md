# Qualidade, testes e Definition of Done

## DoR (pronto para desenvolver)
ID de backlog, regras RN/DEC, comportamento feliz e negativo, dependências e parâmetros resolvidos ou tratados como gate, contratos e modelo afetados, responsável pela decisão em aberto. Não criar novas regras por suposição. Escopo e base SHA verificados antes de começar.

## DoD (pronto para marcar verificado)
1. Implementação vertical de API/admin/player conforme módulo e contrato, sem placeholders apresentados como funcionalidade pronta.
2. Validação e autorização server-side, testes negativos de cliente/ação/horário, dados sensíveis redigidos. Migrations/seeders compatíveis e idempotentes onde pertinente, sem reset de produção.
3. Testes unitários e feature API (MySQL real para integridade e concorrência), componentes/fluxos frontend, builds TypeScript, lint, contrato OpenAPI, teste integrado da jornada atingida. Documentar comandos, versão/ambiente, saída e falhas. SQLite pode auxiliar, não substitui MySQL.
4. UI responsiva, acessível, pt-BR/UTF-8, feedback de processamento, erros e estados vazios, sem mock fictício em produção. Player por controle remoto e orientação.
5. Segurança, regressão, performance proporcional e custo avaliados; revisões de dados/mídia e logs.
6. Docs/roadmap/backlog/DEC/histórico atualizados; PR completo sem draft, lista de arquivos, evidência SHA/testes, limitações e próxima etapa. Sem merge automático. Marcar Verificado somente depois do merge e revalidação aplicável.

## Matriz de testes críticos por macro
| ME | Casos obrigatórios |
|---|---|
| 01 | setup limpo; login inválido/expirado, inativo, logout/refresh, reset uma vez, TOTP opcional, recuperação; crop e compressão; escopo A vs B, operador livre/atribuído, horário, escalada, últimos privilégios, auditoria sem segredos |
| 02 | cadastro em duas etapas, CPF/CNPJ e faturamento, unidade/ponto, branding próprio; snapshot plano, migração, cota concorrente, fatura idempotente, sandbox/prod, pagamento confirmado/repetido/fora ordem, 5 dias e retorno automático |
| 03 | tamanho/MIME/duração/orientação/quota, render falha e retry, pub prévia e segmentação, vigência, pausa/play/ordem, fallback; bytes contabilizados, backup ZIP checksum e seleção, delete ativo/erro S3/arquivo compartilhado |
| 04 | código expira 1 h, uso único concorrente, credencial isolada/revogada, token sem painel, TV remota, heartbeat 60 s/offline 180 s, loop único/múltiplos, cache/expiração/reconexão, áudio e orientação, ACK/falha de comando, evento deduplicado |
| 05 | widgets vs lista, filtros cross-tenant, 30 dias e 7 dias, TVs sem acesso vs painel, métricas consistentes, export, agregação e limpeza 24m/30d/90d/12m com exceção, sem segredo |
| 06 | E2E dois clientes, gateway sandbox real, S3 autorizado, concorrência/carga, matriz Smart TV física, backup restore, observabilidade/deploy e rollback, revisão jurídica |

## Dados de teste
Dois clientes A/B, cada um com unidade/ponto e conta própria, operador matriz livre/atribuído, usuário sem horário, admin geral, plano snapshot e fatura em estados de teste, anúncios horizontal/vertical e mídia expirada, TVs nunca pareada/online/offline, logs e evento duplicado. Arquivos sintéticos e sem dados pessoais/reais; não usar gravação/música protegida sem autorização. Congelar relógio nos testes de datas e regras de cobrança.
## Protocolo de evidência
Comandos reprodutíveis em README de cada app; testar install/lock, PHP lint/testes, npm ci/build/test, OpenAPI, MySQL, integração e player. Registrar contagem de testes e casos ignorados. Teste não executado = não verificado. Gate externo bloqueado não significa bug, nem sucesso. Metas de performance e orçamento serão definidas com workload e TVs; medir tráfego/GB, tempo de parear/publicar, P95 API, latência de reconciliação, jobs e armazenamento antes de otimizar.

## Evidência ME-01 em revisão

- API: Pint e PHPUnit aprovados; 22 testes e 106 asserções em SQLite em memória. Cobertura inclui sessão, reset, TOTP, avatar, RBAC, escopo entre clientes, delegação, horário, CRUD, auditoria, request ID e seeds repetíveis.
- Admin: cinco testes Node nativos e build TypeScript/Vite aprovados. A busca de clientes usa paginação e filtro para não depender de carregar a matriz inteira no navegador.
- Contrato: OpenAPI 3.1 em docs/api/openapi.yaml parseado como YAML; route:list registrou 36 rotas versionadas incluindo as rotas Fortify/Sanctum.
- Não verificado: MySQL real, E2E de navegador, filas/workers, SMTP/SES, S3, Mercado Pago, carga, Smart TVs físicas e produção. A suíte SQLite não substitui esses gates.

## Evidência ME-02 em revisão

- API: `vendor/bin/pint --test` e `vendor/bin/phpunit --colors=never` aprovados; **29 testes e 151 asserções**, SQLite em memória. A suíte cobre cadastro/isolamento de clientes, CPF/CNPJ, perfil de faturamento, unidades/pontos/TVs, branding privado, versão/snapshot de plano, cotas de usuário/TV, primeira fatura idempotente, Checkout/Pix por fake, HMAC e duplicidade do webhook, aviso/suspensão/liberação e preservação de status cadastral.
- Admin: `npm ci`, `npm test` (**5/5**) e `npm run build` TypeScript/Vite aprovados. A navegação comercial está conectada ao shell existente e respeita as permissões retornadas pela API. Não é E2E de navegador.
- Contrato: OpenAPI `1.0.0-me02` atualizado com clientes, billing profile, unidades/pontos/TVs, branding, planos, assinaturas, faturas, teste de integração e webhook. `php artisan route:list --path=api/v1 --json` registrou 81 rotas versionadas no estado atual.
- Segurança financeira: dinheiro em centavos, tokens Mercado Pago cifrados no banco, modo sandbox/produção separado, payload de auditoria redigido, HMAC `x-signature`, consulta autoritativa do pagamento e idempotência por evento/pagamento. Nenhuma credencial real foi incluída.
- Não verificado: MySQL real/concorrência de banco, credencial Mercado Pago sandbox/prod, S3/Intervention em storage remoto, SMTP/SES, filas/workers reais, E2E de browser, player/Smart TV, carga e produção. Fake de gateway e SQLite são evidência de unidade/feature, não homologação externa.

## Evidência ME-03 em revisão

- Implementação: migration incremental para ledger de mídia, jobs de processamento/exportação/render, serviços de mídia/publicidade/manifesto, controllers versionados e feature Admin `MediaContent.tsx`. A cobertura planejada inclui upload de imagem privado, isolamento A/B, processamento/ocupação, arquivar/restaurar/excluir com motivo, publicidade segmentada, preview obrigatório, publicação versionada, fallback e ZIP com confirmação humana.
- Admin: `npm test` (**5/5**) e `npm run build` TypeScript/Vite aprovados neste ambiente após a inclusão da biblioteca e publicidade. `git diff --check` aprovado.
- API: a suíte `MediaAdvertisingTest.php` foi adicionada, mas não pôde ser executada neste executor porque os binários `php` e `composer` não estão disponíveis no PATH. Portanto não há contagem PHP aprovada para esta macro e não se deve declarar a API executada.
- Não verificado: PHP/Pint/PHPUnit, route:list, OpenAPI parseado por ferramenta, MySQL real, S3/IAM, worker FFmpeg/FFprobe, ZIP/ZipArchive no runtime, filas reais, concorrência de cota, browser E2E, telemetria de reprodução, Smart TVs e produção. Esses gates permanecem abertos.

## Evidência ME-04 em revisão

- Admin: `npm test` (**5/5**) e `npm run build` TypeScript/Vite aprovados após a inclusão de `TvMonitoring.tsx`. A feature cobre pendências de pareamento, aprovação/recusa, filtros, resumo, drilldown, comandos e revogação. Não é E2E de navegador.
- TV: `npm ci`, `npm test` (**2/2**) e `npm run build` TypeScript/Vite aprovados. Os testes cobrem orientação da viewport e composição do caminho da API; o fluxo de pareamento/reprodução ainda precisa de teste de browser e aparelho real.
- API: `TvRuntimeTest.php` foi incluído para pareamento, credencial, heartbeat, manifesto, eventos, comandos e monitoramento, mas não foi executado porque `php` e `composer` não estão disponíveis neste executor. Não declarar PHPUnit/Pint/route:list como aprovados.
- Contrato: OpenAPI `1.0.0-me04` atualizado com rotas públicas de pareamento, sessão de TV, manifesto, heartbeat, comandos/ACK, playback, monitoramento, revogação e URL assinada de mídia; YAML parseado com PyYAML.
- Qualidade de segurança: código público e segredo de polling são distintos; token de dispositivo é opaco/hash/revogável; painel mantém sessão stateful sem JWT; mídia do player revalida dispositivo e manifesto; eventos possuem dedupe; heartbeat atualiza estado sem log por requisição.
- Não verificado: MySQL real/concorrência, S3/IAM, filas/workers, FFmpeg/FFprobe, ZipArchive, Mercado Pago, SMTP, browser E2E, carga, codecs/autoplay/fullscreen, cache em navegador de Smart TV e aparelhos físicos. A autorização offline efetiva permanece 0 conforme DEC-028.

## Evidência ME-05 incorporada na cadeia

- Admin: npm test aprovou 7/7 testes e npm run build passou com TypeScript/Vite. A nova suíte cobre formatadores do dashboard; a interface possui cards clicáveis, filtros de período, gráficos leves, drilldown, central de alertas e estados de erro/vazio/carregamento.
- API: foi adicionada a suíte BiOperationTest.php para escopo matriz/cliente, idempotência de alertas, leitura/resolução auditada e agregação diária repetível. PHP/Pint/PHPUnit/route:list não puderam ser executados neste executor porque o binário php não está disponível no PATH.
- Contrato: OpenAPI 1.0.0-me05 foi ampliado para dashboard, alertas, retenção e holds; validação YAML executada com PyYAML, totalizando 101 rotas e 50 schemas.
- Retenção: parâmetros seedados são 24 meses de auditoria, 30 dias de sessão TV, 90 dias de playback detalhado e 12 meses de agregados. A rotina possui dry-run, aplicação agendada, holds e histórico; política financeira genérica não foi aplicada.
- Não verificado: MySQL 8.x, concorrência de limpeza/agregação, S3/filas, browser E2E, exportação BI, carga, integração Mercado Pago, Smart TVs e revisão jurídica da retenção. A evolução oficial permanece 0/59 código e 0/8 homologação até merge/revalidação/DoD.

## Evidência ME-06 em execução

- PR [#9](https://github.com/paulodias-dev/tv-indoor/pull/9) aberto sem draft sobre `feat/me05-bi-operacao`; não fazer merge automático antes da revisão e dos gates externos.
- Segurança/hardening: `PaymentReconciliation` agora exige valor e moeda presentes e compatíveis antes de marcar a fatura como paga; payload incompleto/divergente recebe `amount_mismatch`. `SubscriptionService` bloqueia a criação concorrente de assinaturas em andamento por lock da linha do cliente.
- API: adicionados `SecurityBoundaryTest.php` e caso de webhook sem dados financeiros completos em `CommercialTest.php`. Os testes não foram executados porque PHP, Composer e PHPUnit não estão disponíveis neste executor.
- Automação: `node scripts/qa-static.mjs --run-frontend` executado com **19 PASS, 0 FAIL e 2 BLOCKED** nesta continuação; valida estrutura, lockfiles, segredos, fronteiras de autenticação, headers, MIME de upload, OpenAPI, backlog QA e hardening financeiro, além de executar Admin/TV. Os bloqueios foram PHP/Composer e cliente MySQL ausentes; o modo `--strict` transforma esses bloqueios em falha.
- Contrato/documentação: criado `docs/qa/README.md` com matriz QA-01–QA-08, pré-requisitos, comandos, evidências, critérios de segurança, jornada comercial/TV, storage, custo, deploy, rollback e aceite.
- Não verificado/bloqueado: MySQL e concorrência real, Mercado Pago sandbox, AWS/S3/IAM, FFmpeg/ZipArchive/filas, SMTP, browser E2E, carga, Smart TVs físicas, backup/restore, deploy/HTTPS e produção. A automação estática não substitui esses gates.
- Percentual oficial: 0/59 código verificado e 0/8 homologação verificada. QA-01 entra em revisão técnica; QA-02–QA-08 permanecem bloqueados até o ambiente e as autorizações existirem.

## Continuação ME-06 — hardening QA-01

- API: headers globais de segurança registrados no bootstrap; HSTS condicional a HTTPS; rate limit de mídia do player com chave derivada de IP/dispositivo; upload de mídia com MIME detectado no servidor, arquivo não vazio e extensão canônica.
- Testes: `SecurityBoundaryTest.php` ganhou cobertura dos headers e do comportamento de HSTS sobre HTTP. PHP/PHPUnit continuam não executáveis neste executor sem o binário PHP.
- Automação: `qa-static.mjs` passou a verificar registro dos headers, CORS sem wildcard com credenciais, endurecimento do upload e arquivos de configuração obrigatórios.
- Não verificado: runtime PHP, MySQL, proxy HTTPS real, browser E2E, S3, workers, Smart TVs e demais gates externos. Não promover os checks estáticos a homologação.


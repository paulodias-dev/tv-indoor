# Histórico de entregas e evidências

| Marco | Data | Referência | Status e evidência |
|---|---|---|---|
| Inicialização | 28/12/2026 | main commit 22f3f27514c4fe720a60bd92716b5d5af1d97fe7 | README inicial |
| ME-00 | 28/12/2026 | PR #1, merge SHA 0484b08ad1359cdc2b5f5f0e2b89c6b077947863 | Incorporado; 14 arquivos, conteúdo documental; zero código funcional/testes |
| Detalhamento ME-00 e início ME-01 | 28/12/2026 | Próprio PR que introduz este registro | Documentação completa, backlog e continuidade; base main acima; revisar antes de marcar incorporado |
| Implementação ME-01 — fundação executável | 28/12/2026 | PR desta entrega, base 8c1e4fb220ef392edf78ad1ea77a0f42039b468a | API Laravel 13/Fortify/Sanctum, migrations, seeders, sessão stateful, TOTP, reset, perfil/avatar, RBAC, escopo, horários, auditoria, parâmetros, admin React e OpenAPI. 22 testes PHP/106 asserções e 5 testes JS/build admin aprovados; player mantém 1 teste/build aprovados do scaffold. Status dos 11 itens: Em revisão; não verificados até merge. |
| Implementação ME-02 — clientes e financeiro | 28/12/2026 | PR #4, `feat/me02-clientes-financeiro` → `feat/me01-identidade-acesso`, base `d96fa7976e779304cbc48afba7e07364f7fd2a99`, head `bb8ca725900c4d51a4a6b9b975bd2090a7077f73` | Cadastro/status de clientes, perfil CPF/CNPJ, unidades/pontos/TVs H/V, branding matriz/cliente, planos versionados, assinaturas com snapshot/entitlement, faturas idempotentes, Mercado Pago sandbox/produção, Checkout/Pix, webhook HMAC/reconciliação, lembretes/tolerância/suspensão e telas Admin. 29 testes PHP/151 asserções, Pint/lint, 5 testes JS/build e OpenAPI atualizado. CLI-01–05/FIN-01–09 em revisão; sem verificação até merge + MySQL/gates externos. |

## Modelo para próximas entradas
Data; ME/BL; base SHA, branch, commit/PR e merge (quando confirmado); arquivos e mudanças; RN/DEC afetados; critérios e testes com comandos/resultado/ambiente; pendências, impacto e gate; percentual calculado; próximo passo. Evidência de teste deve indicar se execução real, mock, sandbox ou dispositivo físico. Não apagar registros anteriores.

## Ponto de retomada
Continuar a ME-06 a partir da branch `feat/me06-qa-certificacao` e do PR que será aberto sobre `feat/me05-bi-operacao`. Executar os gates externos na ordem possível — primeiro PHP/Composer/MySQL e controles negativos, depois Mercado Pago sandbox, S3/IAM, workers, SMTP, browser E2E, carga, Smart TVs, backup/restore e deploy — sem transformar a automação Node ou SQLite em homologação. Não inventar preços, limites, política offline, infraestrutura ou autorização de produção; registrar cada evidência no backlog, roadmap e histórico.

## Evidência desta revisão
- BL-FUN-01 parcialmente implementado: admin/ e tv/ têm package.json, package-lock.json, configuração Vite/TypeScript, interface inicial explícita e testes unitários. O admin usa Tailwind e só diagnóstico de health; o player distingue orientação da viewport, sem pareamento real.
- Node v24.24.0 / npm 11.21.3; Vite 7.3.8. Em ambos os diretórios foram executados instalação de dependências, npm test, npm run build. Admin 3 testes aprovados, TV 1 teste aprovado; ambos os builds passaram. Não são testes E2E, de autorização, Smart TV física ou backend. Reinstalação com npm ci e repetição de testes/builds também passaram nos dois aplicativos (4/4 testes, 2/2 builds). O npm emitiu aviso de script postinstall do esbuild não aprovado no ambiente, sem falhar a instalação ou builds.
- Ambiente desta entrega: PHP 8.4.29 isolado no workspace; Composer 2.11.4; Laravel 13.49.0; Fortify 1.45.0; Sanctum 4.5.0; Intervention Image 3.11.10; PHPUnit 12.5.51; Node 24.24.0/npm 11.21.3; Vite 7.3.8. Dependências foram instaladas com lockfile e sem segredos versionados.
- API: cd api && php vendor/bin/pint --quiet e php vendor/bin/phpunit --colors=never: 22 testes/106 asserções, OK, SQLite em memória de teste. route:list --json validado com APP_KEY temporário fora do repositório.
- Admin: npm test 5/5 e npm run build OK. TV: testes/build do scaffold anterior permanecem evidência, sem alteração funcional nesta entrega. Não foram executados E2E de navegador, Smart TV física, Mercado Pago, S3, filas reais ou carga.
- MySQL 8.4.13 foi baixado/verificado e inicializado no workspace; o sandbox recusou a abertura do socket UNIX (Operation not permitted). Portanto migrate:fresh --seed em MySQL real continua gate aberto e nenhum resultado SQLite foi promovido a homologação MySQL.
- Percentuais: 0/59 código verificado (0,00%) e 0/8 homologação (0,00%) na main; 11 itens FUN em revisão neste PR, sem contagem oficial antes do merge.

## Evidência ME-02 em revisão
- API: 29 testes/151 asserções aprovados em SQLite em memória; Pint e lint PHP aprovados. A suíte cobre cadastro e isolamento, CPF/CNPJ, billing profile, estrutura de cliente, branding, versões/snapshot, quotas, faturas, fake gateway, HMAC, duplicidade, scheduler e preservação de status cadastral.
- Admin: npm ci, npm test 5/5 e npm run build aprovados; feature comercial conectada ao menu do painel, com estados de carregamento/erro/vazio e autorização server-side preservada.
- Contratos: OpenAPI 1.0.0-me02 ampliado e route:list registrou 81 rotas versionadas. O player não recebeu pareamento nesta macro.
- Percentual oficial continua 0/59 código e 0/8 homologação enquanto os PRs não foram incorporados. Em revisão: FUN-01–11, CLI-01–05 e FIN-01–09. MySQL real, Mercado Pago, S3, SMTP/filas, browser E2E, carga e Smart TVs continuam gates abertos.

## Evidência ME-03 — mídia e publicidade incorporada na cadeia

- Base lógica: `db3c3993ca96f49b86871dca063033c345f8af67` (merge da ME-02 na cadeia `feat/me01-identidade-acesso`); branch `feat/me03-midias-publicidade`; PR [#5](https://github.com/paulodias-dev/tv-indoor/pull/5) incorporado, head `c2900ef87bc0d9bcad209ec3c979d74de4a072bc`, merge SHA `7e4a2ca387ae52732acf37e2a74253208d9ac5a0`.
- API: migration incremental para `media_assets`, `media_objects`, `media_jobs`, exports, deleções, publicidades, variantes, destinos, versões e revisões de manifesto; serviços de upload/processamento/ledger/backup/reconciliação, publicidade/fallback e manifesto; jobs de FFmpeg, ZIP e render de imagem com música; autorização e auditoria por escopo.
- Admin: biblioteca de mídias com upload, limites iniciais, ocupação, download, arquivar/restaurar/excluir, backup ZIP e feature de publicidades com rascunho, variante, prévia, publicação, pause/play e fallback institucional.
- Contratos: OpenAPI `1.0.0-me03`, 73 paths após inclusão dos contratos de mídia, publicidade e manifesto; `GET /clients/{clientId}/content-manifest` é integração intermediária da ME-03 e não substitui a credencial do player da ME-04.
- Testes executados: Admin `npm test` 5/5, `npm run build` aprovado e `git diff --check`; OpenAPI parseado com PyYAML. Teste PHP/Pint/route:list não executado: PHP e Composer não estão disponíveis no PATH deste executor. MySQL, S3, FFmpeg/FFprobe, ZipArchive, filas reais, E2E e Smart TVs continuam não verificados.
- Regras afetadas: RN-M01–M15, RN-P01–P14, RN-S01–S04; nenhuma decisão comercial de preço, cota contratual real ou política de cache offline foi inventada. Os defaults de mídia são técnicos e continuam editáveis/gateados.
- Percentual: 0/59 itens Verificados (0,00%) e 0/8 gates de homologação (0,00%) oficialmente, pois a cadeia ainda aguarda merge e MySQL/gates externos. Em revisão nesta macro: MID-01–10 e PUB-01–07.

## Evidência ME-04 — player, pareamento e monitoramento incorporada na cadeia

- Base lógica: head remoto da ME-03 `c2900ef87bc0d9bcad209ec3c979d74de4a072bc`, na cadeia `feat/me03-midias-publicidade`; branch `feat/me04-tv-player`; PR [#6](https://github.com/paulodias-dev/tv-indoor/pull/6) incorporado, head `f3dde8bf7854b199bb347b6ba58b004fc8adca19`, base `feat/me03-midias-publicidade`, merge SHA `dc7f8011e16b34a9e26496200fbcf0170024e65b`.
- API: migration de runtime (`tv_pairings`, `tv_credentials`, `tv_states`, `tv_sessions`, `tv_commands`, `tv_play_events`); credencial opaca com hash/rotação/revogação; pareamento público com segredo de polling; aprovação remota atômica; middleware de credencial do player; manifesto próprio com URL assinada; heartbeat, sessões, comandos/ACK, eventos de playback deduplicados e monitoramento com resumo/drilldown.
- Admin: `TvMonitoring.tsx` conectado ao shell, pendências de pareamento, aprovação por código/cliente/ponto, status online/atrasada/offline/nunca conectada, contratado versus cadastrado/online, comandos play/pausa/sync e revogação.
- TV: player real em `tv/src/main.tsx`, pareamento/código, claim de credencial, sessão, manifesto, loop de imagem/vídeo/áudio, preload Cache Storage limitado, heartbeat, comandos, telemetria e recuperação de credencial/rede. A tela institucional/neutra não revela inadimplência.
- Regras preservadas: painel continua stateful sem JWT; TV não recebe senha humana; autorização offline efetiva permanece `0` enquanto DEC-028 não for decidida; cache não libera conteúdo ilimitado.
- Testes executados: Admin `npm test` 5/5 e `npm run build`; TV `npm ci`, `npm test` 2/2 e `npm run build`; `git diff --check`; OpenAPI validado com PyYAML após a atualização. API/PHP/Pint/route:list não foram executados neste executor porque `php` e `composer` não estão disponíveis no PATH.
- Não verificado: MySQL real, S3/IAM, filas, FFmpeg/FFprobe, ZipArchive, browser E2E, Mercado Pago, carga, autoplay/codecs/fullscreen e Smart TVs físicas. O teste `api/tests/Feature/TvRuntimeTest.php` foi adicionado para a suíte, mas aguarda executor PHP.
- Percentual oficial permanece 0/59 código verificado (0,00%) e 0/8 homologação (0,00%) até merge e DoD. TV-01–11 entram em revisão nesta macro; a próxima macro funcional é ME-05 — BI, alertas, drilldowns, auditoria, retenção e parâmetros.

## Evidência ME-05 — BI operacional, alertas e retenção incorporada na cadeia

- Base lógica: head remoto incorporado da ME-04 `f3dde8bf7854b199bb347b6ba58b004fc8adca19`; branch `feat/me05-bi-operacao`; PR [#7](https://github.com/paulodias-dev/tv-indoor/pull/7) incorporado sem draft, base `feat/me04-tv-player`, merge SHA `d995dcaa81ad81e8280a932b689959cc2f70efe7`; head da entrega `ce7404e7d97f4ab1bd831749d4966f93df19936`.
- API: migration para alertas BI, agregados diários de playback, execuções de retenção e holds; serviços de dashboard/drilldowns, alertas deduplicados, agregação idempotente e retenção parametrizada; controllers, permissões, auditoria, comandos Artisan e scheduler; filtros de auditoria por evento, resultado, cliente e período.
- Admin: dashboard operacional com indicadores, gráficos leves, tabelas de clientes, filtros, drilldowns sob demanda e central de alertas; painel de retenção em configurações com simulação, aplicação, histórico e holds; shell e estilos responsivos atualizados.
- Contratos e docs: OpenAPI `1.0.0-me05`, 101 rotas e 50 schemas após parse YAML; regras de negócio BI, arquitetura, banco, backlog, roadmap, qualidade e este histórico atualizados.
- Testes executados: Admin `npm test` 7/7, `npm run build` e `git diff --check`; OpenAPI parseado com PyYAML. A suíte `api/tests/Feature/BiOperationTest.php` foi incluída, mas PHP, Composer, PHPUnit, Pint e `route:list` não estão disponíveis neste executor.
- Regras: alertas são deduplicados por fingerprint, consultas seguem escopo de cliente e permissões, resolução/leitura/agregação/retenção são auditadas, holds impedem limpeza elegível e dados financeiros ficam fora da retenção automática.
- Não verificado: PHPUnit/Pint/route-list, MySQL real e concorrência, S3/filas, exportação BI, browser E2E, carga, Mercado Pago, Smart TVs e homologação de retenção em produção. Não promover teste local de Admin/OpenAPI a homologação.
- Percentual oficial permanece 0/59 itens de código verificados (0,00%) e 0/8 gates de homologação (0,00%) enquanto a cadeia não passar pelo DoD completo. BL-BI-01–06 entram em revisão nesta entrega.

## Evidência ME-06 — QA, segurança e ativação incorporada na cadeia

- Base lógica: PR #7 incorporado na cadeia, merge SHA `d995dcaa81ad81e8280a932b689959cc2f70efe7`; PR [#9](https://github.com/paulodias-dev/tv-indoor/pull/9) incorporado na branch `feat/me05-bi-operacao`, merge SHA `fc57c47e77f9734e64f16b47c43866f051d424b5`; entrega `fd6b62f1f2c1a61990d0d2b2bc9a279d38401cbe`.
- Hardening API: reconciliação Mercado Pago não confirma pagamento sem valor/moeda válidos e iguais à fatura; tentativa incompleta/divergente permanece `amount_mismatch`. Criação de assinatura usa lock transacional da linha do cliente para reduzir duplicidade concorrente.
- Segurança/testes: `SecurityBoundaryTest.php` cobre anonimato, fronteira matriz/cliente, proteção de configurações e separação da credencial de TV; `CommercialTest.php` cobre webhook aprovado sem dados financeiros completos. PHP/PHPUnit não puderam ser executados neste executor.
- Automação e documentação: `scripts/qa-static.mjs` com modo JSON/strict/frontend; `docs/qa/README.md` com os oito gates, critérios, comandos e protocolo de evidência; README de scripts, API, Admin, arquitetura, financeiro, backlog, roadmap e qualidade atualizados.
- Verificação local executável: `node --check scripts/qa-static.mjs` e `node scripts/qa-static.mjs --run-frontend --json` resultaram em 17 PASS, 0 FAIL e 2 BLOCKED; Admin/TV tiveram `npm test` e `npm run build` aprovados; OpenAPI parseado em 101 paths/50 schemas; `git diff --check` aprovado. Bloqueios: PHP/Composer e cliente MySQL ausentes, além de Mercado Pago sandbox, S3/IAM, filas/FFmpeg/ZipArchive, SMTP, browser E2E, carga, Smart TVs, backup/restore, HTTPS/deploy e produção.
- Percentual oficial permanece 0/59 código verificado e 0/8 homologação verificada. QA-01 entra em revisão técnica; QA-02–QA-08 continuam bloqueados até o ambiente/autorização correspondentes.

## Continuação ME-06 — QA-01 hardening

- Base: branch `feat/me06-qa01-hardening` criada sobre `fc57c47e77f9734e64f16b47c43866f051d424b5`, head incorporado do PR #9 na cadeia da ME-05. PR desta continuação será aberto sem draft e sem merge automático.
- Implementação: middleware global de headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP mínima e HSTS somente em HTTPS); allowlist de MIME real com extensão canônica e rejeição de arquivo vazio; rate limit do download de player com IP + dispositivo; teste negativo dos headers.
- Evidência local: `node --check scripts/qa-static.mjs`, `node scripts/qa-static.mjs --run-frontend --json`, testes/builds de Admin e TV e `git diff --check`; **19 PASS, 0 FAIL e 2 BLOCKED**. OpenAPI parseado em 101 paths/50 schemas.
- Pendências: PHP/PHPUnit/Pint/route:list, MySQL/concorrência, HTTPS real, CORS com domínio autorizado, S3, workers, browser E2E, carga e Smart TVs continuam não verificados.


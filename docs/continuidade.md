# Handoff — continuação entre IA e programadores

## Repositório oficial
https://github.com/paulodias-dev/tv-indoor — monorepo, branch main. Não confundir com Meu Comercial e seus repos. Administrador geral e cliente usam admin; TV usa tv; backend único api. docs/ é fonte de verdade. Leia AGENTS.md e instruções locais, não confiar em lembrança de outro chat.

## Procedimento para cada nova sessão
1. Confirmar acesso, branch principal, SHA, árvore, PRs abertos e estado de merge. Não presumir que um PR entregue foi incorporado; se aberto, ver se contém dependências da próxima fase e evitar duplicação/trabalho conflitante.
2. Ler docs/README.md, escopo, decisões, regras relevantes, backlog, roadmap, histórico, arquitetura, modelos e contratos. Verificar código de fato contra documentos, reconciliar divergência com decisão aprovada e usuário se material.
3. Selecionar próxima **macroentrega completa** em ordem de dependências. Identificar todos os itens BL e condições pendentes. Não alterar arquitetura/negócio sem registrar DEC e aprovação quando material. Se escopo continuar, utilizar defaults aprovados, não chutar preço, offline ou cobrança.
4. Criar branch de trabalho a partir da main confirmada ou base explicitamente aprovada. Preservar alterações existentes; não resetar banco real, não misturar outros repositórios.
5. Implementar verticalmente API, admin e TV quando pertinente. Documentar OpenAPI, migrations, seeders, testes, regras e UX. Verificar controles negativos. Na ME-01, ler DEC-032 antes de alterar autenticação: o painel usa sessão stateful e o player ainda não tem credencial. Não criar placeholders como feature pronta; mock somente teste ou demo explícita.
6. Executar testes e builds; se ambiente indisponível, tentar alternativa autorizada, registrar bloqueio e não declarar sucesso. Atualizar docs na mesma branch: backlog status/evidência, roadmap, histórico, decisão se mudou. Calcular progresso conforme roadmap.
7. Abrir PR completo **sem draft** e não fazer merge automático. Descrever alterações por módulo, casos cobertos, comandos/testes, pendências/gates, evolução e próxima macroentrega. Após merge conferido, atualizar status com referência.
8. Se houver troca de responsável, entregar checkpoint exato: base/head, branch/PR, itens concluídos e incompletos, comandos/ambiente, blockers, arquivos-chave e próximo passo. Não dividir entrega sem motivo, não trocar stack por conveniência.

## Comando de continuidade sugerido
> Leia AGENTS.md e toda a documentação de docs/README.md, docs/decisoes.md, docs/regras-negocio, docs/backlog.md, docs/roadmap.md e docs/historico.md na main atual de paulodias-dev/tv-indoor. Confirme SHA, PRs abertos/merges e o código existente. Execute a próxima macroentrega completa, preservando as regras aprovadas e contratos, sem inventar parâmetros pendentes, com testes e atualização documental rastreável. Entregue PR não draft, sem merge automático, testes executados e não executados, percentuais separados de código/homologação, pendências e próxima implementação resumida. Se a macro anterior não estiver terminada, conclua-a primeiro ou indique o gate real.

## Checkpoint desta ME-01

Base: main 8c1e4fb220ef392edf78ad1ea77a0f42039b468a. Entrega: branch feat/me01-identidade-acesso, PR a ser aberto sem draft. Código implementado: api Laravel 13 executável, admin com identidade/permissões e contrato OpenAPI; tv não recebeu funcionalidade nova. Testes locais: API 22/106, admin 5/build, YAML válido; MySQL socket bloqueado pelo executor. Próximo passo após revisão/merge: executar a mesma suíte contra MySQL 8.x, validar migrate:fresh --seed em ambiente descartável e somente depois iniciar ME-02.

## Checkpoint desta ME-02

Base lógica: head da `feat/me01-identidade-acesso` (`d96fa7976e779304cbc48afba7e07364f7fd2a99`) enquanto o PR da ME-01 aguarda revisão. Branch de trabalho: `feat/me02-clientes-financeiro`, PR #4 apontando para `feat/me01-identidade-acesso`, head `bb8ca725900c4d51a4a6b9b975bd2090a7077f73`, sem merge automático. Não trocar a base para `main` sem resolver a ME-01, para não repetir código.

Implementado: cadastro e situação de clientes; perfil de cobrança CPF/CNPJ; unidades, pontos/setores e inventário básico de TVs; branding matriz/cliente com upload privado e reprocessamento; planos versionados sem preços seedados; assinatura com snapshot e entitlement; fatura idempotente; Mercado Pago sandbox/produção configurável; Checkout/Pix adapters; webhook HMAC e reconciliação; avisos, tolerância de cinco dias, suspensão e reativação; telas comerciais do Admin; OpenAPI, schema, backlog e histórico atualizados.

Evidências locais: API 29 testes/151 asserções em SQLite, Pint, lint PHP e route:list com 81 rotas versionadas; Admin 5 testes e build TypeScript/Vite; OpenAPI validado como YAML com 54 paths. Não verificados: MySQL real, Mercado Pago com credencial, S3/SMTP/filas reais, E2E de browser, Smart TVs e carga.

Regras que não podem ser inventadas na retomada: preços/limites comerciais reais (DEC-027), múltiplas faturas/chargeback/tributos/migração de plano (DEC-030), e-mail/infra/domínios/dispositivos (DEC-029). Próxima macro funcional depois do aceite é ME-03 — biblioteca de mídia, processamento e publicidade; só iniciar após revisar a sequência dos PRs e executar o gate MySQL possível.

## Checkpoint desta ME-03

Base lógica: `db3c3993ca96f49b86871dca063033c345f8af67`, merge do PR #4 na cadeia `feat/me01-identidade-acesso`. Branch: `feat/me03-midias-publicidade`, PR [#5](https://github.com/paulodias-dev/tv-indoor/pull/5) incorporado com head `c2900ef87bc0d9bcad209ec3c979d74de4a072bc` e merge SHA `7e4a2ca387ae52732acf37e2a74253208d9ac5a0`. Não trocar a base para `main` porque ela não contém integralmente o encadeamento da ME-02.

Implementado: biblioteca privada por cliente/matriz; upload com MIME/tamanho e cota de plano; Intervention Image com derivado/miniatura; jobs de vídeo/áudio via FFmpeg; ledger de objetos e resumo de bytes; filtros de uso; arquivamento/restauração; exclusão definitiva com motivo, vínculos, fallback e auditoria; download assinado; exportação ZIP com manifesto/expiração/confirmação humana; reconciliação dry-run; CRUD de publicidade; variantes H/V; imagem com áudio renderizada em fila quando FFmpeg está disponível; preview obrigatório; publicação versionada; vigência, pause/play, ordem, segmentação unidade/ponto/TV; fallback institucional; manifesto com revisão/URLs temporárias; Admin `MediaContent.tsx`; OpenAPI e documentação atualizados.

Evidências: Admin `npm test` 5/5 e `npm run build` aprovados; OpenAPI YAML válido com PyYAML; `git diff --check` aprovado. Bloqueios deste executor: `php` e `composer` ausentes, portanto não houve PHPUnit/Pint/route:list; MySQL real, S3/IAM, workers FFmpeg/filas, ZipArchive, E2E e Smart TVs ainda não foram homologados. A próxima macro, após revisão/aceite e gates da ME-03, é ME-04 — pareamento, player, cache, heartbeat, telemetria e monitoramento.

## Checkpoint desta ME-04

Base lógica: head remoto da ME-03 `c2900ef87bc0d9bcad209ec3c979d74de4a072bc`, branch `feat/me03-midias-publicidade`, PR #5 incorporado. Branch de trabalho: `feat/me04-tv-player`; PR [#6](https://github.com/paulodias-dev/tv-indoor/pull/6) incorporado, head `f3dde8bf7854b199bb347b6ba58b004fc8adca19`, base `feat/me03-midias-publicidade`, merge SHA `dc7f8011e16b34a9e26496200fbcf0170024e65b`. Não trocar para `main`, porque a cadeia anterior ainda não foi incorporada à branch principal.

Implementado nesta macro: runtime de TV em migration/modelos/serviços/controllers; pareamento público com código e segredo de polling; aprovação remota com cliente/ponto/cota; credencial opaca exclusiva, hash/rotação/revogação; player com sessão, manifesto, mídia assinada, loop, fallback, preload limitado, heartbeat, comandos/ACK e playback em lote deduplicado; monitoramento Admin com resumo, filtros, drilldown e revogação; OpenAPI e documentação atualizados.

Evidências locais: Admin `npm test` 5/5 e `npm run build`; TV `npm ci`, `npm test` 2/2 e `npm run build`; `git diff --check`; OpenAPI parseado com PyYAML. PHP/Composer não estão disponíveis neste executor, portanto PHPUnit/Pint/route:list não foram executados. MySQL, S3/IAM, workers/filas, FFmpeg, ZipArchive, E2E, Mercado Pago e Smart TVs físicas permanecem gates.

Restrições: autorização offline continua efetivamente em zero conforme DEC-028; o cache local técnico não substitui autorização. Não marcar TV-01–11 como Verificado antes do merge, suíte PHP, MySQL e homologação aplicável. A ME-04 foi incorporada na cadeia; a próxima implementação é a ME-05 registrada abaixo.

## Checkpoint desta ME-05

Base lógica: head remoto incorporado da ME-04 `f3dde8bf7854b199bb347b6ba58b004fc8adca19`, na branch `feat/me04-tv-player`. Branch de trabalho: `feat/me05-bi-operacao`; PR [#7](https://github.com/paulodias-dev/tv-indoor/pull/7) incorporado, base `feat/me04-tv-player`, head `ce7404e7d97f4ab1bd831749d4966f93df19936`, merge SHA `d995dcaa81ad81e8280a932b689959cc2f70efe7`.

Implementado: dashboard BI operacional, cards e gráficos leves, drilldowns de clientes/login/faturas/TVs/alertas/playback/armazenamento; alertas deduplicados e auditáveis; agregação diária idempotente; retenção de auditoria, sessões, playback bruto e agregados com parâmetros, simulação, aplicação e holds; filtros adicionais de auditoria; permissões, scheduler, OpenAPI, migration, modelos, seed, testes e documentação.

Evidências locais: Admin `npm test` 7/7 e `npm run build` aprovados; OpenAPI `1.0.0-me05` parseado com 101 rotas e 50 schemas; `git diff --check` aprovado. A suíte `api/tests/Feature/BiOperationTest.php` foi adicionada, mas PHP/Composer/PHPUnit/Pint/route:list não estão disponíveis neste executor. MySQL real, S3/filas, browser E2E, exportação BI, carga, Mercado Pago e Smart TVs permanecem gates.

Restrições: escopo e permissões devem ser revalidados em ambiente PHP/MySQL; dados financeiros estão excluídos da retenção automática; holds e execução de retenção são auditáveis; o percentual oficial continua 0/59 código e 0/8 homologação até DoD completo. A ME-05 foi incorporada; a próxima macro é a ME-06 de QA, certificação e ativação.

## Checkpoint desta ME-06

Base lógica: PR #7 incorporado, merge SHA `d995dcaa81ad81e8280a932b689959cc2f70efe7`; PR [#9](https://github.com/paulodias-dev/tv-indoor/pull/9) incorporado na branch encadeada `feat/me05-bi-operacao`, merge SHA `fc57c47e77f9734e64f16b47c43866f051d424b5`; entrega anterior `fd6b62f1f2c1a61990d0d2b2bc9a279d38401cbe`.

Implementado nesta etapa: hardening de reconciliação financeira e criação concorrente de assinatura; testes negativos de fronteira de segurança, webhook incompleto e separação painel/player; verificador estático QA com JSON, strict e execução opcional dos frontends; runbook profissional QA-01–QA-08; atualização de backlog, roadmap, histórico, qualidade, arquitetura, regras financeiras e READMEs.

Evidências registradas na entrega incorporada: `node --check scripts/qa-static.mjs` e `node scripts/qa-static.mjs --run-frontend --json` resultaram em 17 PASS, 0 FAIL e 2 BLOCKED; `npm test`/`npm run build` de Admin e TV passaram; OpenAPI foi parseado em 101 paths/50 schemas e `git diff --check` passou. A suíte PHP/Pint/route:list não foi executada por ausência de PHP/Composer. MySQL real, Mercado Pago sandbox, AWS/S3, filas, SMTP, browser E2E, carga, Smart TVs, backup/restore, HTTPS/deploy e produção permanecem gates bloqueados.

Não transformar o verificador estático em certificação: QA-01 só poderá ser verificado após executar a suíte API e controles negativos em MySQL; QA-02–QA-08 exigem as contas, infraestrutura, dispositivos e autorizações descritos em `docs/qa/README.md`.

## Continuação desta ME-06 — QA-01 hardening

Branch de trabalho: `feat/me06-qa01-hardening`, criada sobre o head incorporado `fc57c47e77f9734e64f16b47c43866f051d424b5` da branch `feat/me05-bi-operacao`. Escopo: headers de segurança, HSTS condicional, endurecimento do MIME/extensão de upload, rate limit do download do player e testes estáticos/negativos correspondentes. PR desta continuação será aberto sem draft e sem merge automático.

Evidência local desta continuação: `node --check scripts/qa-static.mjs`, `node scripts/qa-static.mjs --run-frontend --json`, testes/builds de Admin e TV e `git diff --check`; resultado do verificador: **19 PASS, 0 FAIL e 2 BLOCKED**. OpenAPI continua válido em 101 paths/50 schemas.

Restrições: PHP/Composer/MySQL continuam ausentes neste executor; nenhuma homologação externa será declarada. Depois desta entrega, a retomada correta é executar QA-01 em PHP/MySQL e, na sequência, os gates QA-02–QA-08 com as contas e dispositivos autorizados.


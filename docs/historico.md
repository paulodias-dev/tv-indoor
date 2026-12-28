# Histórico de entregas e evidências

| Marco | Data | Referência | Status e evidência |
|---|---|---|---|
| Inicialização | 28/12/2026 | main commit 22f3f27514c4fe720a60bd92716b5d5af1d97fe7 | README inicial |
| ME-00 | 28/12/2026 | PR #1, merge SHA 0484b08ad1359cdc2b5f5f0e2b89c6b077947863 | Incorporado; 14 arquivos, conteúdo documental; zero código funcional/testes |
| Detalhamento ME-00 e início ME-01 | 28/12/2026 | Próprio PR que introduz este registro | Documentação completa, backlog e continuidade; base main acima; revisar antes de marcar incorporado |
| Implementação ME-01 — fundação executável | 28/12/2026 | PR desta entrega, base 8c1e4fb220ef392edf78ad1ea77a0f42039b468a | API Laravel 13/Fortify/Sanctum, migrations, seeders, sessão stateful, TOTP, reset, perfil/avatar, RBAC, escopo, horários, auditoria, parâmetros, admin React e OpenAPI. 22 testes PHP/106 asserções e 5 testes JS/build admin aprovados; player mantém 1 teste/build aprovados do scaffold. Status dos 11 itens: Em revisão; não verificados até merge. |

## Modelo para próximas entradas
Data; ME/BL; base SHA, branch, commit/PR e merge (quando confirmado); arquivos e mudanças; RN/DEC afetados; critérios e testes com comandos/resultado/ambiente; pendências, impacto e gate; percentual calculado; próximo passo. Evidência de teste deve indicar se execução real, mock, sandbox ou dispositivo físico. Não apagar registros anteriores.

## Ponto de retomada
Completar ME-01; validar dependências efetivas, banco real, identidade e controles. Não considerar documentação como implementação. O escopo aprovado do PR #1 não foi substituído; foi detalhado com IDs.

## Evidência desta revisão
- BL-FUN-01 parcialmente implementado: admin/ e tv/ têm package.json, package-lock.json, configuração Vite/TypeScript, interface inicial explícita e testes unitários. O admin usa Tailwind e só diagnóstico de health; o player distingue orientação da viewport, sem pareamento real.
- Node v24.24.0 / npm 11.21.3; Vite 7.3.8. Em ambos os diretórios foram executados instalação de dependências, npm test, npm run build. Admin 3 testes aprovados, TV 1 teste aprovado; ambos os builds passaram. Não são testes E2E, de autorização, Smart TV física ou backend. Reinstalação com npm ci e repetição de testes/builds também passaram nos dois aplicativos (4/4 testes, 2/2 builds). O npm emitiu aviso de script postinstall do esbuild não aprovado no ambiente, sem falhar a instalação ou builds.
- Ambiente desta entrega: PHP 8.4.29 isolado no workspace; Composer 2.11.4; Laravel 13.49.0; Fortify 1.45.0; Sanctum 4.5.0; Intervention Image 3.11.10; PHPUnit 12.5.51; Node 24.24.0/npm 11.21.3; Vite 7.3.8. Dependências foram instaladas com lockfile e sem segredos versionados.
- API: cd api && php vendor/bin/pint --quiet e php vendor/bin/phpunit --colors=never: 22 testes/106 asserções, OK, SQLite em memória de teste. route:list --json validado com APP_KEY temporário fora do repositório.
- Admin: npm test 5/5 e npm run build OK. TV: testes/build do scaffold anterior permanecem evidência, sem alteração funcional nesta entrega. Não foram executados E2E de navegador, Smart TV física, Mercado Pago, S3, filas reais ou carga.
- MySQL 8.4.13 foi baixado/verificado e inicializado no workspace; o sandbox recusou a abertura do socket UNIX (Operation not permitted). Portanto migrate:fresh --seed em MySQL real continua gate aberto e nenhum resultado SQLite foi promovido a homologação MySQL.
- Percentuais: 0/59 código verificado (0,00%) e 0/8 homologação (0,00%) na main; 11 itens FUN em revisão neste PR, sem contagem oficial antes do merge.


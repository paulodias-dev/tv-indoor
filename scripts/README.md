# Scripts

## Verificador estático de QA

`qa-static.mjs` é um verificador sem dependências externas para a ME-06. Ele confere a estrutura do monorepo, lockfiles, arquivos de ambiente, padrões de segredo, fronteira entre sessão humana/player, contrato OpenAPI, presença dos oito gates e endurecimentos de cobrança. Com `--run-frontend`, também executa os testes e builds do Admin e do player.

```bash
node scripts/qa-static.mjs
node scripts/qa-static.mjs --run-frontend
node scripts/qa-static.mjs --run-frontend --strict --json
```

Sem `--strict`, um gate externo indisponível aparece como `BLOCKED` e não é convertido em falso sucesso. Em homologação, usar `--strict` para impedir aceite quando faltar PHP/MySQL, ferramenta ou evidência exigida. Nunca salvar credenciais, payloads de produção, URLs assinadas ou dados pessoais nos relatórios.

O runbook completo, a matriz QA-01–QA-08 e o protocolo de evidência estão em [`docs/qa/README.md`](../docs/qa/README.md).

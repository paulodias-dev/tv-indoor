# Histórico de entregas e evidências

| Marco | Data | Referência | Status e evidência |
|---|---|---|---|
| Inicialização | 28/12/2026 | main commit 22f3f27514c4fe720a60bd92716b5d5af1d97fe7 | README inicial |
| ME-00 | 28/12/2026 | PR #1, merge SHA 0484b08ad1359cdc2b5f5f0e2b89c6b077947863 | Incorporado; 14 arquivos, conteúdo documental; zero código funcional/testes |
| Detalhamento ME-00 e início ME-01 | 28/12/2026 | Próprio PR que introduz este registro | Documentação completa, backlog e continuidade; base main acima; revisar antes de marcar incorporado |

## Modelo para próximas entradas
Data; ME/BL; base SHA, branch, commit/PR e merge (quando confirmado); arquivos e mudanças; RN/DEC afetados; critérios e testes com comandos/resultado/ambiente; pendências, impacto e gate; percentual calculado; próximo passo. Evidência de teste deve indicar se execução real, mock, sandbox ou dispositivo físico. Não apagar registros anteriores.

## Ponto de retomada
Completar ME-01; validar dependências efetivas, banco real, identidade e controles. Não considerar documentação como implementação. O escopo aprovado do PR #1 não foi substituído; foi detalhado com IDs.

## Evidência desta revisão
- BL-FUN-01 parcialmente implementado: admin/ e tv/ têm package.json, package-lock.json, configuração Vite/TypeScript, interface inicial explícita e testes unitários. O admin usa Tailwind e só diagnóstico de health; o player distingue orientação da viewport, sem pareamento real.
- Node v24.24.0 / npm 11.21.3; Vite 7.3.8. Em ambos os diretórios foram executados instalação de dependências, npm test, npm run build. Admin 3 testes aprovados, TV 1 teste aprovado; ambos os builds passaram. Não são testes E2E, de autorização, Smart TV física ou backend. Reinstalação com npm ci e repetição de testes/builds também passaram nos dois aplicativos (4/4 testes, 2/2 builds). O npm emitiu aviso de script postinstall do esbuild não aprovado no ambiente, sem falhar a instalação ou builds.
- Bloqueio: php, composer e mysql não instalados/disponíveis no executor; não inicializada API Laravel; nenhum teste PHP/MySQL, integração MP/S3 ou dispositivos físicos executado. Próximo: terminar FUN-01 com runtime, depois FUN-02–11. Percentuais: 0/59 código verificado (0,00%) e 0/8 homologação (0,00%).

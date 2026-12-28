# Diretrizes obrigatórias — TV Indoor

## Antes de alterar
- Leia docs/README.md, docs/requisitos/escopo.md, docs/decisoes.md, regras relevantes, docs/roadmap.md, docs/backlog.md e docs/historico.md. Confirme branch main, SHA e PRs abertos. Obedeça docs/continuidade.md para não reiniciar tarefas.
- Este monorepo oficial contém Laravel 13/MySQL, admin React TypeScript Vite/Tailwind e player React TypeScript Vite independente. Não duplicar painel cliente; não inventar microserviços ou funcionalidades.
- Preservar decisões aprovadas. Propostas e pendências não são regras aprovadas; solicitar decisão quando necessário, registrar DEC e atualizar RN/BL/testes. Não inserir preços, credenciais ou janela offline presumidos.

## Código e banco
- pt-BR e UTF-8 para interface/documentação; código e tabelas em inglês, snake_case no banco, nomes curtos, índices e constraints abaixo de 64 caracteres, InnoDB/utf8mb4. Migrations reversíveis quando seguras; não resetar/destruir produção. Money exato, UTC, FKs e transações. Commitar lockfiles.
- API versionada, OpenAPI, auth humana stateful com Laravel Fortify/Sanctum conforme DEC-032 e credencial separada para TV; validar escopo, ação, horário e estado no servidor. Sem autorização só por UI; testar isolamento inclusive buscas/arquivos/filas/BI e escalada de privilégios. Não aceitar bearer JWT no painel sem novo ADR.
- Laravel controllers finos, validação, policies e services/actions quando úteis, Eloquent; evitar duplicar regras. React components/features, typed API client central, estados explícitos de erro/carregamento/vazio; mobile-first, teclado/acessibilidade; player operável por controle remoto e sem carregar admin.
- Segredos nunca no Git/log/frontend; criptografar credenciais configuráveis, chave de bootstrap externa. Upload validado, S3 privado, links temporários, processamento em filas FFmpeg/Intervention Image. Não criar log por heartbeat; dedupe eventos e retenção.

## Entregas e evidência
- Entregar macro completa, com critérios de docs/backlog.md e docs/qualidade/README.md; dependências abertas são blockers explícitos. Não fragmentar sem motivo ou declarar placeholder pronto.
- Testes API e integração (MySQL real para constraints e corridas), frontend e builds, OpenAPI, negativos de autorização, versões e comandos registrados; não declarar testes não executados.
- PRs completos sem draft, sem merge automático; atualizar histórico, roadmap/backlog, regras/decisões se pertinentes junto ao código. Status Verificado apenas com merge e critérios comprovados. Percentual do código e homologação calculados separadamente (não contabilizar documentação).
- Relatório final: PR/base SHA, entregáveis, evidências, pendências, progresso fundamentado e próxima macroentrega.


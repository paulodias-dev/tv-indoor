# Diretrizes obrigatórias
- Monorepo Laravel 13 (PHP compatível com Composer), MySQL, React TypeScript Vite e Tailwind no admin; player independente e leve.
- Português brasileiro na interface e documentação, UTF-8; código e tabelas em inglês, snake_case no banco, nomes curtos, índices e constraints com nomes abaixo de 64 caracteres, InnoDB, utf8mb4. Migrations reversíveis; evitar comandos destrutivos em produção.
- API versionada, OpenAPI, autenticação JWT para usuários (decisão técnica inicial sujeita à validação), credencial separada para TVs; validar escopo, ação e horário no servidor. Testar isolamento e escalada de privilégios.
- Segredos nunca no Git, logs ou frontend; criptografar credenciais configuráveis; chave de criptografia e bootstrap fora do banco. Validar uploads, usar storage privado e URLs temporárias.
- Mobile-first no admin, acessibilidade, feedback de carregamento/erro, sem duplicar painéis; player operável por controle remoto.
- Testes de API, integração, frontend e build; não declarar testes não executados. MySQL real para homologar constraints. Documentar contratos e alterações.
- PRs completos sem draft, sem merge automático; informar evidências, pendências, progresso fundamentado e próxima macroentrega. Não inventar regras; consultar docs/requisitos/escopo.md.

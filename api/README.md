# API TV Indoor

Laravel 13 + MySQL, API central. A aplicação Laravel não foi inicializada nesta revisão: ambiente de execução atual não possui PHP, Composer nem MySQL. Não existe endpoint de health, login ou CRUD funcional. Não apresentar contratos propostos como implementados.

## Retomada da ME-01
1. Disponibilizar PHP/Composer compatíveis com Laravel 13 e extensões requeridas, MySQL de teste e acesso ao registro Composer. Validar versões e requisitos oficiais. Inicializar skeleton Laravel 13 em diretório temporário limpo com Composer, incorporar ao api/ preservando este README e AGENTS.md; versionar composer.lock e .env.example, não vendor/.env.
2. Configurar MySQL, locale pt_BR, migrations, seeders e contrato OpenAPI versionado; rota GET /api/v1/health com HTTP 200 e corpo JSON {"status":"ok"} sem detalhes sensíveis, alinhada ao admin.
3. Validar ADR auth (JWT é proposta), implementar todos BL-FUN-02–11, com políticas/isolamento, auditoria, TOTP, perfil e foto Intervention Image. Testar dependências com Composer e suite em MySQL real.
4. Documentar comandos reais de execução e resultados no histórico; não avançar nova macro com FUN incompleta. Sem migrate:fresh em ambiente populated/produção.

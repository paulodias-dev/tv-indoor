# Admin TV Indoor

Fundação React + TypeScript + Vite + Tailwind. Painel único para matriz e clientes. Esta versão é apenas a infraestrutura visual inicial e diagnóstico de API, sem login, sessão, credencial ou dados simulados como funcionalidades prontas. A tela mostra indisponibilidade até backend real. Não usar em produção.

## Desenvolver
Node 22.18+ na linha 22 ou Node 24+ (testado Node 24.24.0, npm 11.21.3). Dependências resolvidas no package-lock.json.
```sh
npm ci
npm test
npm run build
npm run dev
```
Porta 5173. Copie .env.example para .env.local se necessário e configure VITE_API_BASE_URL; só HTTPS fora de loopback; nenhum segredo VITE_.
Contrato de diagnóstico proposto: GET /api/v1/health com status HTTP 200 e JSON {"status":"ok"}, sem autenticação/segredos; API não implementada ainda. Testes unitários verificam URL, ausência de configuração e resposta de saúde/falhas; não são teste de integração Laravel.
Próximo: concluir API, ADR auth e contratos, rotas de login, recuperação/reset, sessão/2FA, perfil e permissões conforme FUN-02–11.

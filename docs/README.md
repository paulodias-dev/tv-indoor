# Base de conhecimento do TV Indoor

Versão 1.1 — 28/12/2026. Este diretório é a fonte de verdade do produto e do desenvolvimento, inclusive para troca de IA ou de equipe. Não depende do histórico de chat.

## Ordem de leitura obrigatória
1. [Visão e escopo aprovado](requisitos/escopo.md) — decisões originais.
2. [Requisitos do produto e jornadas](requisitos/produto.md) — objetivos, atores, UX e fronteiras.
3. [Registro de decisões](decisoes.md) — aprovadas, recomendações técnicas e pendências sem aprovação.
4. [Regras de negócio](regras-negocio/README.md) — requisitos normativos com identificadores.
5. [Parâmetros](regras-negocio/parametros.md) — valores iniciais e quem pode alterá-los.
6. [Arquitetura](arquitetura/README.md), [modelo de dados](banco-de-dados/README.md) e [contratos API](api/README.md).
7. [Roadmap](roadmap.md), [backlog](backlog.md) e [qualidade](qualidade/README.md).
8. [Runbook de QA e ativação](qa/README.md).
9. [Infraestrutura](infraestrutura/README.md), [continuidade](continuidade.md) e [histórico](historico.md).

## Convenções
- RN identifica regras de negócio, BL identifica itens entregáveis, ME identifica macroentregas e DEC identifica decisões.
- **Aprovado**: requisito confirmado pelo proprietário ou explicitamente aceito na conversa. **Diretriz técnica**: proposta de implementação que preserva o negócio, revisável mediante evidência. **Pendente**: decisão ainda necessária; não transformar em constante de negócio nem presumir aprovação.
- Os contratos e modelos propostos não são endpoints ou tabelas já existentes; código validado e documento devem convergir.
- Em divergências, prevalece a decisão aprovada mais recente, registrada em DEC, com atualização de regras, backlog, testes e roadmap. Não alterar regras silenciosamente.
- Progresso é verificável por PR, SHA, testes e critério de aceite. Não contar documentação como código funcional.

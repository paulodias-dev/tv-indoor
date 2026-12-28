# Clientes, unidades, pontos e identidade

| ID | Regra e critério |
|---|---|
| RN-C01 | Primeiro cadastro: nome comercial/empresa, responsável, telefone, e-mail e status. Logo e endereço não bloqueiam cadastro básico. Validar e normalizar e-mail/telefone; não exigir preenchimento duplicado para iniciar contato. |
| RN-C02 | Perfil de faturamento deve estar completo antes de ativar assinatura ou cobrar: CPF/CNPJ válido, nome/razão social, endereço de cobrança completo e e-mail financeiro. Dados de cobrança separados dos da unidade. Não presumir obrigação fiscal além do requisito; validar política jurídica. |
| RN-C03 | Cliente pode ter várias unidades; cada unidade possui pontos/setores de exibição; cada TV pertence a um ponto de um único cliente. Exemplo: Mercado A / Loja Centro / Hortifrúti / TV 01. Não obrigar o pequeno comércio a gerir filial complexa: fluxo simples de unidade padrão quando necessário, sem registros fictícios invisíveis. |
| RN-C04 | TV e ponto podem ter orientações horizontal ou vertical; a orientação efetiva da TV é usada na programação. Mudança de ponto/cliente requer autorização e revalidação de cotas/programa; jamais mover credencial entre clientes sem novo vínculo seguro. |
| RN-C05 | Identidade global da matriz e identidade do cliente: nome, logo, cores e imagem de fundo customizáveis. Prévia, proporção/crop e compressão, fallback visual padrão. Cliente só edita as próprias preferências com permissão; não sobrescrever identidade global. |
| RN-C06 | Administrador pode atribuir atendimento a operador(es) ou deixar cliente livre. Listas, BI, pesquisa e ações seguem RN-I07. |
| RN-C07 | Cliente pode gerenciar equipe, pontos, telas e mídia de sua empresa, se a matriz concedeu ações. Administrador do cliente não pode ultrapassar plano, suspensão ou autoridade global. |
| RN-C08 | Diferenciar situação cadastral da situação financeira e da conectividade; cliente ativo cadastral não significa assinatura paga ou TV conectada. Exibir estados separados no painel e filtros. |
| RN-C09 | Desativação/remoção de cliente deve impedir operações e revogar autorização aplicável, preservar histórico e contabilizar arquivos. Não apagar dados de cobrança por cascata; política de encerramento/portabilidade a validar. |
| RN-C10 | Exclusões de unidade/ponto com TV ou programação vinculada exigem aviso e resolução explícita; não criar TVs órfãs. |

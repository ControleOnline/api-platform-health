## Ponto de entrada

- A documentação funcional e de regras deste modulo vive na **wiki do proprio repositório** e na wiki principal da API.
- Regras transversais de qualidade vivem em `https://github.com/ControleOnline/agents-mcp/blob/master/agents/skills/controleonline/shared-quality-code-quality/SKILL.md`.
- Este arquivo deve ficar curto e servir apenas como ponte para as fontes oficiais.

| Categoria | Destino |
| --- | --- |
| Home do módulo | https://github.com/ControleOnline/api-platform-health/wiki |
| Wiki principal da API | https://github.com/ControleOnline/api-community/wiki |
| Visões do app (`APP_TYPE`) | https://github.com/ControleOnline/app-community/blob/master/MODOS_OPERACAO.md |

### Visão deste módulo

`api-platform-health` é o **backend de saúde da pessoa física** (`HealthDevice`, `HealthMetric`, `HealthGoal`, resumo em `/health_summary`) usado pelo app `ACT` e pelas tools MCP de saúde.

- Dados de saúde são sensíveis: toda leitura e escrita é restrita à pessoa do usuário autenticado (`HealthSecurityExtension`, processors e `HealthCurrentPeople`). A UI não substitui esse enforcement.
- Qualquer pessoa autenticada usa os endpoints, sempre sobre os próprios dados. Não aceite id de pessoa na requisição.
- Valores de saúde não entram em log: `HealthPrivacyLogWriter` tira as entidades daqui do log de auditoria, que a equipe consegue ler.
- Sincronização em lote é idempotente por `(people, type, externalId)`.
- Datas são gravadas e lidas em UTC (`HealthClock`), porque a API troca o fuso padrão do PHP conforme o usuário.
- Totais do dia (`HealthTotals`): dentro de um aparelho, um intervalo que se sobrepõe a outro maior é ignorado; aparelhos que mandam intervalos curtos se completam (no mesmo horário vale o maior, horários diferentes se somam); quem manda só o total do dia concorre por inteiro; sono de dois aparelhos nunca se soma.
- `POST /health_device_reports` guarda o registro técnico da conexão Bluetooth (até 64 KB, os 20 mais recentes por pessoa). É dado de saúde e não há leitura pela API.

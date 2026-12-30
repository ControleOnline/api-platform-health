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

`api-platform-health` é o **backend de saúde da pessoa física** (`HealthDevice`, `HealthMetric`) usado pelo app `ACT` e pelas tools MCP de saúde.

- Dados de saúde são sensíveis: toda leitura e escrita é restrita à pessoa do usuário autenticado (`HealthSecurityExtension` + processors). A UI não substitui esse enforcement.
- Sincronização em lote é idempotente por `(people, type, externalId)`.

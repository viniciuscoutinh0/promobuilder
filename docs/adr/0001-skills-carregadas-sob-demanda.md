# 0001. Skills do agente carregadas sob demanda

Data: 2026-11-14. Status: aceita. Alterada pela ADR 0008 (skills do catálogo).

## Contexto

Todas as regras do agente de código estão num único Blade (`resources/views/ai/code-agent.blade.php`). O prompt cresce a cada fatia (SDK, SQLite, datasets) e vai inteiro em toda chamada, mesmo quando a tarefa não precisa daquela regra. Gerações diferentes seguem padrões diferentes porque não há guia de composição (página, formulário, tabela).

## Decisão

- Cada skill é um arquivo `resources/agent-skills/{nome}/SKILL.md` com frontmatter `name` e `description`.
- O system prompt lista só nome e descrição de cada skill.
- A tool `load_skill(name)` devolve o corpo da skill.
- Skills são mantidas pela plataforma e versionadas no repo. O usuário não edita skills. (A ADR 0008 acrescenta skills do catálogo, cadastradas por admin.)
- As regras longas do Blade migram para skills: `sqlite-data`, `company-datasets` e as regras do SDK. Skills novas: `design-system`, `forms`, `crud-page`, `testing`.

## Consequências

- Prompt base menor e regras mais detalhadas sem custo fixo por chamada.
- O agente pode não carregar a skill certa. Mitigação: descrições claras e evals medindo o resultado.
- Regras de segurança e de "como trabalhar" ficam no Blade, sempre presentes.

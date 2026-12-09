# 0014. Tipo de projeto com template, prompt e pacotes próprios

Data: 2026-12-09. Status: aceita.

## Contexto

A plataforma tem um template só (`resources/project-template`), e o prompt do agente, as skills, o build e a lista de pacotes permitidos supõem um app React. O modo apresentação usa o mesmo fluxo, mas não precisa de CRUD, formulários, e-mail nem tabelas por pessoa, e precisa de layouts de slide, apresentador e exportação. Um recurso de slides dentro de um app comum misturaria as duas coisas no mesmo projeto, no mesmo prompt e no mesmo build.

## Decisão

- O projeto ganha `kind` (`app` ou `deck`), escolhido na tela "Novo" e fixo depois. Não há conversão entre tipos.
- Cada tipo tem template (`resources/project-template` e `resources/deck-template`), prompt do agente e lista de pacotes permitidos próprios. A lista continua sendo o `package.json` do template, agora por tipo.
- As skills declaram para qual tipo servem (`types` no cabeçalho do `SKILL.md`). O agente só vê as do tipo do projeto.
- O builder recebe o tipo e escolhe a validação de cada um (o deck valida o `deck.ts`, ADR 0015).

## Consequências

- Um prompt e um conjunto de skills enxutos por tipo deixam o agente mais certeiro.
- Uma mudança que vale para os dois tipos (design system, SDK, componentes de UI) precisa chegar aos dois templates.
- Um terceiro tipo entra pelo mesmo caminho: template, prompt, skills e validação próprios.

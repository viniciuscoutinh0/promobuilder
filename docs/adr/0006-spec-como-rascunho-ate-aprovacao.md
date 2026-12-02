# 0006. A spec do modo Planejar é um rascunho até a aprovação

Data: 2026-12-02. Status: aceita.

## Contexto

No modo Planejar, o agente grava o `SPEC.md` com `write_file`. O `GenerateChange` faz commit dele no fim da resposta, como a versão "Spec do app", com build (fatia 9). O `SPEC.md` do projeto muda antes de a pessoa ler e aprovar a spec. Descartar uma spec ruim exigia restaurar uma versão.

## Decisão

- No modo Planejar, o `SPEC.md` que o agente escreve vira um **rascunho** guardado na resposta (`messages.spec_draft`, com o estado em `messages.spec_state`). O workspace é descartado no fim: sem commit, sem versão, sem build.
- Antes de rodar o agente no modo Planejar, o rascunho pendente, se houver, é escrito no workspace (sem commit), para o agente lê-lo e revisá-lo. O rascunho novo substitui o anterior, que fica "substituído".
- O cartão do rascunho tem "Editar" (muda só o rascunho), "Descartar" e "Aprovar e gerar app". Aprovar grava o `SPEC.md` como versão "Spec do app" e manda o pedido de construir.
- Fora do modo Planejar nada muda: o agente atualiza o `SPEC.md` junto com o código, na mesma versão.

## Consequências

- O `SPEC.md` do projeto só muda com uma aprovação explícita, e descartar não deixa rastro no histórico de versões.
- O rascunho vive no banco, não no git: não aparece na aba Código nem no preview até ser aprovado.
- O eval da entrevista aprova o rascunho no lugar do antigo "Gerar app".

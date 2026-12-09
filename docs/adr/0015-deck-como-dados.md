# 0015. O deck é uma lista tipada de slides, não TSX livre

Data: 2026-12-09. Status: aceita.

## Contexto

O deck precisa sair como `.pptx` editável, com texto e gráficos nativos, além do deck web ao vivo. Se o agente escrevesse um componente TSX por slide, como escreve páginas, só daria para exportar uma imagem de cada slide. Também seria difícil manter o visual consistente entre gerações e editar um título sem passar pelo agente.

## Decisão

- O agente escreve `src/deck.ts`: uma lista tipada de slides, cada um com layout, campos, dados e notas do apresentador.
- O template traz os layouts. O mesmo dado alimenta o React do deck web e o gerador de `.pptx`.
- O layout `custom` (TSX livre) é a saída de emergência; na exportação ele sai como imagem.
- O build valida o `deck.ts` (layout existe, campos obrigatórios, até 40 slides, consultas aprovadas), e erro de validação é falha de build com auto-fix.
- Visual Edits editam os campos no `deck.ts`, marcados pelos layouts, sem o agente.

## Consequências

- Exportação fiel e editável, e visual consistente entre decks.
- Um layout novo é trabalho da plataforma (template, exportador, validação e skill), não do agente.
- O agente tem menos liberdade visual; o que não cabe nos layouts vai para `custom` e perde a edição no PowerPoint.

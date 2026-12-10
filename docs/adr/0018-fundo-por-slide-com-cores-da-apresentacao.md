# 0018. Cada slide tem o seu fundo, com as cores das apresentações da Promofarma

Data: 2026-12-10. Status: aceita.

## Contexto

As apresentações da Promofarma ("Loja Inteligente", dezembro de 2026) seguem um padrão: selo do logo no topo, quarto de círculo e quadrados arredondados vermelhos no canto, cards brancos sobre cinza, faixa vermelha com o recado do slide e fundos que se alternam entre cinza claro, preto e vermelho. O deck do PromoBuilder tinha um tema só para o deck inteiro (claro ou escuro), com as cores do design system dos apps (`#E3001B`), e não reproduzia esse padrão.

## Decisão

- Cada slide tem um fundo (`tone`): `claro`, `escuro` ou `vermelho`. Sem `tone`, a capa e o encerramento são vermelhos, a divisória de seção é preta e os outros seguem o `theme` do deck.
- As cores dos três fundos ficam em `src/deck/tones.css`, arquivo da plataforma, com o vermelho das apresentações (`#C10000`, `#940000`, `#ED0000`). Cada fundo redefine as variáveis do design system dentro do próprio slide, então os layouts e os gráficos seguem o fundo sem classe própria. O design system dos apps não muda.
- A fonte continua Geist, a do design system, por escolha da equipe; a das apresentações é Outfit. Nenhuma das duas vem no Office: o `.pptx` cai numa fonte do sistema onde a Geist não está instalada, como já acontecia.
- O exportador lê as cores de um slide de cada fundo e pinta cada slide do `.pptx` com as do seu fundo. A posição das formas do canto e o caminho dos logos ficam no `contract.json`.
- Layouts novos que o padrão usa: `cards` (cards numerados, como a pauta), `steps` (números em sequência até um resultado), `stats` (um número grande e outros menores) e `tags` (grupos de códigos, como lojas). Campos novos: `eyebrow` em todo slide, `highlight` nos de conteúdo, `note` nos indicadores, `tag` na seção e `footer` no deck.

## Consequências

- Um deck antigo ganha o visual novo no próximo build, porque `src/deck/` é sempre a cópia da plataforma; o `deck.ts` dele continua válido.
- O vermelho dos slides não é o mesmo do app que mostra o deck. Mudar as cores das apresentações é mexer só em `tones.css`.
- As formas, o selo e o rodapé são desenhados de novo em cada slide do `.pptx`, não num slide mestre: quem edita no PowerPoint pode movê-los ou apagá-los.

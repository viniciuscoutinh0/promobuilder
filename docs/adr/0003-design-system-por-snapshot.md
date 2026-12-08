# 0003. Design system da Promofarma por snapshot de tokens sobre shadcn

Data: 2026-11-14. Status: aceita.

## Contexto

Apps gerados usam shadcn/ui com tokens padrão (Inter, paleta neutra), e o estilo varia entre gerações. A Promofarma tem um design system só de tokens (`@promofarma/design-tokens`): cores em três classes, temas `claro`/`escuro` via `data-tema`, três pilhas de fonte, espaçamento, raio e sombra. Ele não tem componentes nem escala tipográfica. O builder não tem rede, então não pode instalar um pacote de registry interno no build.

## Decisão

- Snapshot do `tokens.json` commitado no repo da plataforma.
- O comando `php artisan promobuilder:sync-design-tokens` gera o CSS do template. Atualizar o DS é copiar o novo snapshot e rodar o comando de novo.
- shadcn continua como camada de componentes. Suas variáveis CSS apontam para os tokens do DS (`--primary` = `marca`, `--primary-foreground` = `sobre-fill`, etc.).
- Tokens sem equivalente no shadcn viram cores Tailwind.
- Dark mode só por `data-tema` via `@custom-variant dark`, com script anti-flash. Os apps são claros: o tema escuro só entra quando a pessoa pede, sempre com o `ThemeToggle` do template, e nunca segue o `prefers-color-scheme` do sistema (revisto em 2026-12-08).
- Escala tipográfica: a do Tailwind, até o time de design definir uma.
- A mudança vale só para projetos novos. Projetos existentes não têm arquivos sobrescritos.

## Consequências

- Mudança no DS exige ação manual (novo snapshot e sync). Um teste garante que todo token usado no CSS existe no snapshot.
- Projetos antigos ficam com o visual antigo até alguém pedir a migração.

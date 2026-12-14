# 0020. Acesso a dados da empresa por pessoa, com fontes livres e globais

Data: 2026-12-14. Status: aceita. Substitui a permissão por projeto da seção "Sistemas da casa" do `docs/design.md`.

## Contexto

O dono pedia acesso a um dataset ou query em cada projeto, e o admin aprovava o mesmo dado várias vezes para a mesma pessoa. Alguns dados não precisam de aprovação, como uma lista de lojas, mas passavam pelo mesmo fluxo.

## Decisão

- Cada dataset e query tem duas flags no admin: **Requer permissão** (`is_restricted`) e **Uso global** (`is_global`). Juntas, dão três modos (`SourceAccess`):
  - **Com aprovação** (as duas marcadas, padrão): o dono pede uma vez, o admin aprova, e a aprovação vale em todos os projetos de que a pessoa é dona, inclusive os que ela criar depois. Com "Requer permissão" marcada, "Uso global" fica marcada e travada: o pedido por projeto deixou de existir. Ao desmarcar "Requer permissão", "Uso global" também é desmarcada: abrir um dado para todos os projetos é sempre um clique à parte.
  - **Livre** (nenhuma marcada): o dono clica "Usar neste projeto" e o dado vale na hora, sem admin (`project_data_sources`). Ele pode remover depois.
  - **Global** (só "Uso global"): todos os projetos já usam, sem fazer nada, e a IA recebe o schema em todos eles.
- Só o dono do projeto pede acesso ou adiciona uma fonte livre. Editores e viewers usam o que o projeto do dono tem.
- `GrantableSource::scopeUsableBy` é o único lugar que decide o que um projeto lê: uma fonte global, uma aprovação do dono do projeto, ou uma fonte que o projeto adicionou. O gateway, o build e o contexto do agente passam todos por ele.
- Uma aprovação continua valendo se o admin depois desmarcar "Requer permissão": trocar uma flag nunca derruba um app aprovado. Só revogar tira o acesso.
- Revogar a aprovação de uma pessoa corta o dado em todos os projetos dela, inclusive nos apps publicados, na próxima chamada.
- Quando o admin muda uma fonte de livre para "Requer permissão", os projetos que a tinham adicionado continuam com ela: cada dono ganha uma aprovação, para nenhum app publicado quebrar. Quando o admin tira "Uso global" de uma fonte global, os projetos perdem o dado, porque nunca o escolheram.
- A migração transformou cada pedido de projeto num pedido do dono. Quando a mesma pessoa tinha estados diferentes para o mesmo dado, ficou o mais aberto: aprovado, depois aguardando, depois recusado.

## Consequências

- Uma aprovação libera mais do que antes: vale em todos os projetos da pessoa, não só naquele em que ela pediu.
- Cada fonte global aumenta o prompt do agente em todo projeto. O formulário avisa isso no resumo do modo.
- O admin de "Acessos" lista pessoas, não projetos.

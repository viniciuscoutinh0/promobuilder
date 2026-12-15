# 0021. Análises por um rastreador do builder, sem dados pessoais na tela

Data: 2026-12-15. Status: aceita. Issue #105.

## Contexto

O dono de um app quer saber se as pessoas usam o app publicado, como na página Analytics do Lovable. Os apps do Builder são internos e todo acesso passa pelo login da empresa, então a plataforma sabe quem abriu cada página. As fontes de tráfego do Lovable (Google, links, Direto) não fazem sentido aqui: todo mundo entra direto.

## Decisão

- O builder injeta um script pequeno (`.docker/builder/tracker.js`) só no build publicado, nunca no preview nem no código que a IA escreve. A cada troca de rota, o script manda o caminho para o gateway (`POST /_api/analytics/view`, só no host publicado).
- O script manda só o caminho, e sem a query string. Quem abriu a página sai do cookie de sessão do app, nunca do script.
- O gateway guarda uma linha por página vista (`app_page_views`), com o departamento da pessoa naquele momento e o dia em São Paulo. A página é agrupada: sem query string nem `#`, e com números e ids longos trocados por `:id`. Uma visita começa quando a pessoa fica 30 minutos sem ver nenhuma página do app.
- Quem participa do projeto (dono, editores e viewers) não conta.
- A tela mostra só números agregados, nunca nomes. As abas trocam as fontes de tráfego do Lovable por departamentos: "Todos", até 5 departamentos e "Outros". Um departamento só vira aba com 3 pessoas ou mais no período, e "Outros" segue a mesma regra. Assim nenhuma aba aponta para uma pessoa.
- As páginas vistas ficam 90 dias. Depois, o comando diário `promobuilder:prune-app-page-views` guarda os totais do dia em `app_daily_analytics` e apaga as linhas.

## Consequências

- Apps publicados antes desta mudança só começam a contar na próxima versão publicada. A tela avisa isso quando não há visitas.
- O script depende do roteamento do navegador (`history.pushState`). Um app que troca de tela sem mudar a URL conta uma página só.
- A aba de um departamento pequeno some, e as visitas dele aparecem só em "Todos". Em times pequenos o gráfico perde detalhe, de propósito.
- Os totais diários guardados para sempre ainda não aparecem na tela, que vai até 90 dias. Servem para um período maior no futuro.

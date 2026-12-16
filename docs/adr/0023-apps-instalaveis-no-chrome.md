# 0023. Apps publicados instaláveis no Chrome, com manifest sem login

Data: 2026-12-16. Status: aceita.

## Contexto

As pessoas abrem os apps publicados como abas do navegador. O Chrome oferece "Instalar" (janela própria, ícone na barra de tarefas) para um site com manifest, service worker e HTTPS confiável. No host do app, todo arquivo passa pela checagem de sessão do nginx (`/__pb/check`): sem cookie, a resposta é um redirecionamento para o login. O Chrome busca o manifest e os ícones sem cookie, então um manifest atrás do login nunca seria lido.

## Decisão

- **Só instalar.** O service worker é registrado e não trata nenhuma requisição: nada fica em cache, o app não abre sem rede e nunca serve um build antigo depois de publicar.
- **Só app publicado.** O manifest existe só na produção (`{slug}.apps.<domínio>`), só para projetos do tipo app e só com versão publicada. A prévia e as apresentações não são instaláveis.
- **Servido pela plataforma, sem login.** `/__pb/manifest.webmanifest`, `/__pb/sw.js` (com `Service-Worker-Allowed: /`) e `/__pb/icon-192.png` / `icon-512.png` são rotas do Laravel no host do app. O nginx já manda `/__pb/` ao Laravel sem `auth_request`. Eles expõem só o nome do projeto e o ícone Promofarma; o nome já está no endereço. O app e os dados continuam atrás do login.
- **Gerado na hora.** `name` é o nome do projeto e `short_name` o mesmo até 12 caracteres, senão a primeira palavra. Fundo e tema brancos, `display: standalone`, `start_url` e `scope` `/`. Renomear o projeto muda o manifest sem publicar de novo.
- **Ícone único.** A cruz Promofarma em vermelho (`resources/pwa/`), a mesma em todos os apps. Um ícone por app fica para quando alguém pedir.
- **Tags no build publicado.** O builder põe o link do manifest, o `theme-color` e o registro do service worker no `index.html` do build publicado (`install-tags.mjs`), como o rastreador do ADR 0021. A IA não alcança esses arquivos.

## Consequências

- Quem conhece o endereço de um app vê o nome dele no manifest, mesmo sem acesso ao app.
- Os apps já publicados viram instaláveis quando uma versão nova é buildada e publicada.
- O "Instalar" só aparece se a máquina confiar no certificado do domínio dos apps.
- Sem botão de instalar dentro do app: o Chrome já mostra um na barra de endereço, e a aba de publicar avisa disso.

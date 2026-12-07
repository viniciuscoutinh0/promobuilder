# 0011. Convites e e-mails de compartilhamento

Data: 2026-12-08. Status: aceita.

## Contexto

O dono só conseguia compartilhar um projeto com quem já tinha entrado no PromoBuilder: a pessoa nasce no primeiro login pelo Entra ID. Para quem ainda não tinha entrado, não havia caminho. E quem recebia um projeto só descobria abrindo a lista de projetos.

## Decisão

- Compartilhar com alguém manda um e-mail: quem compartilhou, o projeto, o papel com o que ele permite e um botão para abrir o projeto. Trocar o papel ou remover alguém não manda nada.
- No modal Compartilhar, o dono também convida por e-mail. Se o e-mail já é de alguém cadastrado (sem diferenciar maiúsculas), vira compartilhamento normal. Se não, fica um **convite** pendente (`project_invitations`: projeto, e-mail, papel, quem convidou) e a pessoa recebe um e-mail de convite.
- No login, os convites pendentes do e-mail que o Entra devolve viram membros com o papel do convite, na mesma transação que cria ou atualiza a pessoa. Se o e-mail do Entra for diferente do digitado, o convite continua pendente e o dono compartilha pelo seletor.
- Só e-mails dos domínios em `PROMOBUILDER_INVITE_DOMAINS` (padrão `promofarma.com.br`): o login é single tenant, então ninguém de fora conseguiria aceitar.
- O convite não expira. O dono troca o papel, reenvia ou cancela pelo menu do convite na lista.
- Os e-mails saem pela fila, depois do commit: uma falha de e-mail nunca desfaz o compartilhamento. O transporte é SMTP (`MAIL_*`), o remetente é `MAIL_FROM_*`, e o link usa `APP_URL`.

## Consequências

- Produção precisa de um SMTP configurado; sem ele, os e-mails falham na fila e o compartilhamento segue valendo.
- Um convite cancelado não apaga o e-mail já enviado: o link leva ao login, e a pessoa só vê o projeto se ainda for membro.
- Trocar o SMTP pelo Microsoft Graph depois é trocar o mailer, sem mudar o fluxo.

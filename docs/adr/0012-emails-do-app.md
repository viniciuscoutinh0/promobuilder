# 0012. E-mails do app pelo gateway, com templates congelados na versão

Data: 2026-12-07. Status: aceita.

## Contexto

Os apps gerados querem mandar e-mail: confirmação de um pedido, aviso de aprovação, notificação para um time. Mas o app é só React/Vite estático, sem backend nem lugar para segredo: tudo no bundle é público. O único caminho privilegiado é o gateway (`/_api`), que confia na sessão do app.

Isso cria um risco que não existe nos e-mails da própria plataforma: qualquer usuário de um app pode chamar o gateway pelo devtools. Se o app mandasse assunto e HTML livres, um app publicado viraria uma ferramenta para mandar o que quiser em nome do remetente da empresa.

## Decisão

- **Recurso do projeto, não conector.** O e-mail é ligado na seção E-mails do menu "Mais" do projeto (`projects.emails_enabled_at`, `emails_enabled_by`). Só o dono liga e desliga; os outros membros veem em modo leitura. Não há aprovação do admin nem catálogo genérico de conectores: generalizar fica para quando houver um segundo recurso desse tipo.
- **Provedor no banco, como a IA (ADR 0009).** O admin cadastra provedores em `mail_providers` (SMTP, Resend, SES; credencial com cast `encrypted`) e escolhe um ativo em `mail_settings`, que também guarda os domínios extras e os limites. Um provedor só fica ativo depois de um envio de teste para o próprio admin. Os projetos não escolhem provedor.
- **Templates, não conteúdo livre.** O app só manda o nome do template e as variáveis, como as queries nomeadas não deixam o app mandar SQL.
  - O template fica no repo do projeto: `emails/<nome>.html` com `{{variavel}}` e `emails/<nome>.json` com assunto e variáveis tipadas. Não há lógica (sem `if`, sem loop) e não é Blade, porque Blade vindo do usuário seria código rodando no servidor.
  - O builder devolve a pasta `emails/` com o build, como faz com `db/`. A plataforma valida cada par, tira o que roda código ou coleta dados (`<script>`, `<form>`, `<iframe>`, atributos `on*`, endereços `javascript:`) e congela os templates na versão (`versions.email_templates`). Uma variável usada num `href` ou `src` precisa ser do tipo `url`. O gateway renderiza da versão servida (último build no preview, versão publicada em produção), escapa todo valor e envolve num layout fixo com o nome do app e o rodapé do PromoBuilder.
- **Regras do envio.**
  - Só transacional. From fixo do provedor, nome exibido = nome do app, Reply-To opcional dentro dos domínios permitidos.
  - To, cc e bcc só para domínios da empresa (`PROMOBUILDER_INVITE_DOMAINS`) mais os domínios extras do admin, no máximo 10 no total.
  - Até 3 anexos em base64, 5 MB no total, tipos permitidos (pdf, png, jpg, csv, xlsx, docx).
  - Limites editáveis: 500 por dia por projeto, contados quando o envio é aceito, e 10 por minuto por sessão.
  - No preview tudo vai para o usuário logado, com `[preview]` no assunto e a lista original no corpo.
  - Não gasta nakanos. Sem agendamento.
- **Fila.** O gateway valida, enfileira (Redis, com retry) e responde `202` com um id. O job confere de novo, na hora de rodar, se o e-mail está ligado, se há provedor ativo e se os domínios valem; senão o envio vira `canceled` com o motivo. O app consulta com `api.emailStatus(id)`.
- **Log e avisos.** Cada envio guarda só metadados (projeto, usuário, destinatários, template, anexos por nome e tamanho, status, id do provedor, erro), sem corpo, por 90 dias. Uma falha final avisa o dono do projeto pelo mailer da plataforma (`MAIL_*`, não o provedor do app), no máximo um e-mail por projeto por hora, com link para a seção E-mails. Quando o provedor inteiro está falhando, avisa os admins.

## Consequências

- Mudar o texto de um e-mail exige um novo build (e um publish, em produção). É o preço de o app não poder mandar conteúdo livre.
- O agente precisa aprender o formato dos templates: uma skill `email` é carregada sob demanda quando o recurso está ligado.
- Trocar o APP_KEY invalida as credenciais dos provedores, como já acontece com as conexões e com a IA.
- O nginx do gateway precisa aceitar corpo de pelo menos 7 MB, por causa dos anexos em base64.
- Sem unsubscribe: os e-mails são transacionais e vão só para a empresa. Envio em massa seria outro recurso.

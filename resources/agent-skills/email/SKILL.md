---
name: email
description: Load before making the app send an email (a confirmation, a notice to a team, a report with a file), or when the person asks for emails from the app. Only listed while the project's emails are on.
---

# App emails

The platform sends the app's emails: the app picks a template from the `emails/` folder and fills its variables. There is no SMTP, no API key and no other way to send mail; never call another service.

## Templates

Each email is a pair in `emails/` at the project root (not in src/): `emails/<name>.html` and `emails/<name>.json`, with the same kebab-case name (`troca-aprovada`). The build checks them; a refused template fails the build with the reason.

```json
{
  "subject": "Troca {{numero}} aprovada",
  "variables": { "numero": "string", "loja": "string", "link": "url" }
}
```

```html
<h1>Troca {{numero}} aprovada</h1>
<p>A troca da loja {{loja}} foi aprovada e já pode ser retirada.</p>
<p><a href="{{link}}">Ver a troca</a></p>
```

- `subject`: one line, up to 200 characters; it may use the variables.
- Every `{{variable}}` in the subject or the HTML must be declared with a type: `string`, `number` (formatted pt-BR, 1.234,5) or `url` (http or https only). A variable inside `href` or `src` must be `url`. Ids and codes are `string`: as a number, troca 1234 would read 1.234.
- No logic: no if, loops, filters or dots (`{{pedido.numero}}` is refused). For a list, build the text in the app and pass it as one string.
- Write only the content: the platform wraps it in its layout with the app's name and a footer. Plain tags with inline styles (h1, p, a, strong, table, ul). Scripts, forms, buttons, iframes, `on*` attributes and `javascript:` addresses are removed. Images need an absolute https address.
- Text in pt-BR. Values are always escaped: a variable never becomes HTML.

## Sending

```ts
import { pb, PromoBuilderError } from "@/lib/promobuilder";

const { id, status } = await pb.email.send("troca-aprovada", {
  to: "gerente@promofarma.com.br",   // a string or a list
  cc: ["loja12@promofarma.com.br"],  // optional, like bcc
  replyTo: user.email,               // optional
  vars: { numero: "1234", loja: "Loja 12", link: `${location.origin}/trocas/1234` },
});
```

- `vars` takes every declared variable and nothing else, with the right type; otherwise the call fails with code `invalid` and `fields.vars`.
- Recipients and replyTo must be company addresses (the domains the admins allow); up to 10 across to, cc and bcc. Use addresses the person typed or that come from data (`await pb.user.me()` gives the signed-in user's email); never hard-code an outside address.
- The call answers at once with `status: "queued"`: the email goes out in the background. `await pb.email.status(id)` returns `{ id, status, sentAt }`, status `queued`, `sent`, `failed` or `canceled`. Show "E-mail enviado" after `send` resolves; poll status only when the screen must show delivery.
- Attachments: `attachments: [{ filename: "pedido.pdf", content: file }]`, where `content` is a File from an input, a Blob the app generated, or base64. Up to 3 files and 5 MB together, each pdf, png, jpg, csv, xlsx or docx (checked by content, so a .pdf name on a text file is refused).
- Send from an event the person triggers (submit, approval) and only after the data it talks about was saved. Disable the button while sending.

## Errors

`pb.email.send` throws `PromoBuilderError` with `code`:
- `invalid`: wrong recipients, too many, wrong vars or attachments; `error.message` says what. Show it next to the form.
- `not_found`: the template is not in this version; check the name and that the build passed.
- `emails_disabled` or `emails_not_configured`: emails are off for this app; tell the person to turn them on in Mais → E-mails.
- `email_limit`: the daily or per-minute limit was reached; show a toast asking to try later.

Catch it, show a pt-BR toast, and keep what the person typed.

## Preview

In the preview every email goes only to the person testing, with `[preview]` in the subject and a note saying where it would have gone. Tell the person that when they test. The published app sends to the real recipients.

## Tests

The test fake (`installFakePb`) records sent emails in `backend.emails` (template, to, vars, attachments). Assert the call there; never mock fetch by hand.

## Example: confirmation after a form

```ts
const onSubmit = async (values: FormValues) => {
  try {
    const troca = await pb.db.table<Troca>("trocas").create(values);
    const me = await pb.user.me();
    await pb.email.send("troca-registrada", {
      to: me.email,
      vars: { numero: String(troca.id), produto: values.produto, quantidade: values.quantidade },
    });
    toast.success("Troca registrada. Enviamos a confirmação por e-mail.");
    form.reset();
  } catch (error) {
    toast.error(error instanceof PromoBuilderError ? error.message : "Não foi possível registrar a troca.");
  }
};
```

with `emails/troca-registrada.json` declaring `numero: string`, `produto: string`, `quantidade: number`.

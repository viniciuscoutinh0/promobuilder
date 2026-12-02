# 0008. Habilidades do catálogo: admin cadastra, projeto ativa, mensagem força

Data: 2026-12-02. Status: aceita. Altera a ADR 0001.

## Contexto

A ADR 0001 criou as skills da plataforma: arquivos em `resources/agent-skills/`, mantidos no repo, que o agente carrega sozinho com `load_skill`. A empresa quer pacotes de instruções próprios (um guia de UX, um tom de voz de uma área) sem passar por deploy, e quer que a pessoa escolha quando usar um deles, como o seletor de habilidades da Lovable. Pacotes prontos já existem no formato `SKILL.md` + `references/`, por exemplo a `laws-of-ux`.

## Decisão

- Há dois tipos de skill, mostrados juntos na interface como **Habilidades**:
  - **Da plataforma**: as da ADR 0001, sem mudança. Ficam no repo, o agente carrega sozinho e a interface só as mostra para leitura.
  - **Do catálogo**: cadastradas por um admin no painel Admin → Habilidades e guardadas no banco (`agent_skills`, `agent_skill_references`).
- Formato do catálogo: `SKILL.md` com frontmatter `name` e `description` e corpo, mais `references/` opcional (`.md`/`.txt`). O admin envia um `.zip` que preenche o formulário, revisa e salva; o `.zip` não é guardado. Limites: `SKILL.md` até 20 KB, cada referência até 50 KB, até 20 referências, `.zip` até 1 MB.
- `name` é único, em kebab-case e não repete o nome de uma skill da plataforma. `title` é o nome legível mostrado na interface.
- Visibilidade por grupo: sem grupo, a habilidade vale para todos; com grupos, só para os membros deles. Admin vê todas. A permissão é conferida no ato de ativar ou de pôr a etiqueta, não a cada mensagem.
- Uma habilidade do catálogo é usada de dois jeitos:
  - **Ativada no projeto** (painel Habilidades do projeto, policy `update`, até 10 por projeto): o system prompt lista nome e descrição, e o agente carrega o corpo com `load_skill` quando for relevante, como nas skills da plataforma.
  - **Etiqueta na mensagem** (seletor pelo menu + ou por `/`, até 3 por mensagem): o corpo entra no pedido daquela mensagem. Vale no modo Planejar e é herdada pelas tentativas de auto-fix. Os ids ficam em `messages.skills`.
- As referências nunca entram inteiras no prompt. O agente lê com `load_skill(name, reference)`.
- O corpo de uma habilidade do catálogo é instrução, não dado, porque só admin cadastra. Fica abaixo das regras de segurança e de "como trabalhar" do Blade, que vencem em conflito.
- Editar vale a partir da próxima mensagem, sem histórico de versões. Desativar tira a habilidade do seletor e dos projetos e guarda as ativações. Apagar exige a habilidade desativada e remove as ativações.
- O usuário escolhe habilidades, mas não as edita.

## Consequências

- Instruções novas chegam sem deploy, mas sem os evals e o code review que protegem as skills da plataforma. A curadoria é do admin.
- A etiqueta garante que o corpo seja usado; a ativação no projeto herda o risco da ADR 0001 de o agente não carregar a habilidade certa.
- Cada habilidade ativa soma nome e descrição ao system prompt de toda mensagem do projeto. O limite de 10 contém esse custo.
- Mensagens antigas do histórico voltam ao agente só com o texto, sem o corpo das habilidades, para não multiplicar o custo.

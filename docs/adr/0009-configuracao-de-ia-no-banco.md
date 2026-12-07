# 0009. Configuração de IA no banco, com vários provedores

Data: 2026-12-07. Status: aceita.

## Contexto

Até aqui o agente usava só OpenAI. A chave (`OPENAI_API_KEY`) e os modelos (`PROMOBUILDER_MODEL_CODE`, `PROMOBUILDER_MODEL_SMART`) vinham do `.env`, e o `CodeAgent` tinha o provedor fixo em `#[Provider('openai')]`. Trocar de modelo exigia mexer no servidor e reiniciar os workers. Não existia preço em lugar nenhum, então ninguém sabia quanto custava uma resposta.

A tela de análise dos chats (custo por turno) precisa do preço de cada modelo. Os administradores também querem trocar de modelo ou de provedor sem deploy.

## Decisão

- Provedores, modelos e o uso de cada modelo ficam no banco e são editados em `/admin/models`:
  - `ai_providers`: nome, driver, chave, URL e opções do driver. A chave é gravada com a cast `encrypted`, como a senha das conexões.
  - `ai_models`: modelo de um provedor, com preço em USD por 1M de tokens de input, cache lido, cache escrito e output.
  - `ai_settings`: uma linha só, apontando para o modelo do agente de código e para o da última tentativa de autofix.
- São seis drivers: OpenAI, Anthropic, Gemini, Azure OpenAI, OpenRouter e compatível com OpenAI. Cada um mostra só os campos que usa.
- A cada resposta, o app lê a configuração do banco e registra o provedor no `laravel/ai` com `Ai::build()`. Assim, uma troca vale já na resposta seguinte, sem reiniciar os workers.
- Só dá para pôr um modelo em uso depois que um teste passar. O teste é uma chamada mínima com uma tool call, porque o agente depende de ferramentas.
- Uma migration copia uma única vez a configuração que estava no `.env` para o banco. Depois disso o `.env` deixa de ser lido para isso. Se não houver modelo configurado, o chat avisa que a IA não está configurada.
- O custo é calculado na hora de exibir, com o preço atual. Não existe histórico de preços.

## Consequências

- Trocar o APP_KEY invalida as chaves gravadas, como já acontece com as conexões.
- O prompt e as ferramentas foram afinados com modelos OpenAI. Antes de pôr em uso um modelo de outra família, rode `promobuilder:eval`.
- Mudar um preço muda o custo de todas as respostas antigas daquele modelo.
- As evals usam a mesma configuração do banco que o chat.

# 0019. Vídeos da avaliação de IA por busca ao vivo no YouTube, com ids validados

Data: 2026-12-11. Status: aceita.

## Contexto

O onboarding ganhou uma avaliação de IA: o agente conversa com a pessoa, conclui o nível e recomenda vídeos do YouTube alinhados ao que o PromoBuilder oferece. Os vídeos podiam vir de um catálogo curado pelo admin, de uma busca ao vivo na YouTube Data API ou da memória do modelo. A equipe escolheu a busca ao vivo, para não manter um catálogo.

Um modelo que recomenda vídeos de memória inventa links. Uma busca ao vivo não conhece o PromoBuilder nem garante a qualidade do vídeo, e a API dá uma cota de 10.000 unidades por dia (uma busca custa 100).

## Decisão

- O agente da avaliação tem duas tools: `search_youtube` e `finish_assessment`. A busca é fixa em pt/BR, `safeSearch=strict`, `videoDuration=medium` (4 a 20 minutos, sem Shorts nem lives longas) e `videoEmbeddable=true`, com até 3 buscas por resposta.
- Cada vídeo que uma busca devolve fica guardado na avaliação (`found_videos`). `finish_assessment` só aceita ids desse conjunto: um id inventado volta como erro para o agente corrigir, e a avaliação continua aberta.
- O vídeo recomendado é guardado como a busca o devolveu (snapshot), com uma dica escrita pelo agente sobre o que tentar no PromoBuilder. A página nunca busca de novo.
- O alinhamento com a ferramenta vem do prompt: ele descreve os recursos do PromoBuilder, e o agente busca temas gerais que levam até eles.
- A chave fica em `YOUTUBE_API_KEY` no `.env`. Sem ela, ou sem modelo para o papel Onboarding, a avaliação some da navegação.
- Se a busca falhar (cota, rede, chave), a avaliação termina com o nível e sem vídeos, e a página avisa que a busca não funcionou. Embora a avaliação seja feita uma única vez (2026-12-14), essa pessoa pode fazê-la de novo para receber a trilha.

## Consequências

- Nenhum link mostrado é inventado, mas a qualidade do vídeo depende da busca e da escolha do agente: ninguém revisa antes.
- A cota diária limita a cerca de 100 buscas para a empresa toda; com até 3 buscas por resposta, isso dá algumas dezenas de avaliações por dia.
- Um vídeo removido do YouTube continua na lista de quem já o recebeu, como link quebrado.

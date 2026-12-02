# 0007. Arquivos do projeto sem RAG, embeddings ou banco vetorial

Data: 2026-12-02. Status: aceita.

## Contexto

Quem cria um app passa a enviar arquivos ao projeto (Excel, Word, PowerPoint, PDF, imagens) para o agente usar como referência ou como dados (fatia 13). A pergunta é se o agente precisa de RAG: dividir os documentos em pedaços, gerar embeddings e buscar por similaridade num banco vetorial.

Fatos do PromoBuilder:
- Os arquivos de um projeto costumam ser poucos e curtos: uma planilha, um briefing, umas telas de referência.
- Os modelos usados têm janela de contexto grande, e o cache de prompt cobre cerca de 87% da entrada (eval de 2026-12-01).
- Nem o SQL Server nem o SQLite dos projetos têm busca vetorial nativa. Um banco vetorial seria infraestrutura nova, com pipeline de chunks, reindexação e uma recuperação que às vezes erra.
- O `laravel/ai` já oferece Stores gerenciadas do provedor (`file_search`), sem banco nosso.

## Decisão

- Sem RAG nesta entrega. Na hora do upload, cada arquivo vira texto (Word e PowerPoint em markdown, Excel em abas, cabeçalhos e amostra, PDF em texto por página). O agente lê e busca esse texto com ferramentas (`read_upload`, `search_uploads`). As imagens vão ao modelo como imagem.
- Reavaliar quando aparecer um destes casos: documentos acima de cerca de 200 páginas por projeto, ou um app gerado que precise responder perguntas sobre documentos para quem usa o app. Nesse caso, começar pelas Stores gerenciadas do `laravel/ai` antes de qualquer banco vetorial próprio.

## Consequências

- Nenhuma infraestrutura nova além da extração de texto.
- A busca é por palavra, não por sentido. Para os volumes esperados, ler o texto inteiro do arquivo cabe no contexto.
- Um projeto com muitos documentos longos gasta mais tokens por leitura; o limite de 200 MB por projeto e o de 20 MB por arquivo seguram o caso extremo.

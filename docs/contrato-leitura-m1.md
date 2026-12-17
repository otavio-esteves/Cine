# Contrato de leitura do catálogo para M1

Blade e os módulos JavaScript consomem estes formatos. O contrato pode ser implementado como objetos PHP internos. Rotas públicas entregam HTML. O único retorno JSON previsto para o público no MVP é a autorização de reprodução, implementada após a integração de vídeo.

| Forma | Campos |
|---|---|
| Cartão | `id` público estável e opaco, `slug`, `name`, `type` em `film\|series`, `year`, `categories[]` com `slug` e `name`, `art` com `url` e `alt`. |
| Página | `items[]`, `page` iniciando em 1, `limit` de 1 a 48, `total`, `nextPage` numérica ou nula. |
| Detalhes | Campos do cartão, `synopsis`, `credits[]` com `name`, `role` e URL opcional, `classification`, `durationSeconds`, `trailer` opcional e `episodes[]`. |
| Episódio | `id` público estável, `seasonNumber`, `episodeNumber`, `name`, `synopsis` e `durationSeconds`. |
| Autorização | `versionId`, `expiresAt` em UTC, `url` temporária e `tracks[]` com `language`, `label` e URL permitida. |

## Consultas e visibilidade

- `GET /` e `GET /search?q=&category=&page=` aplicam elegibilidade antes da busca, filtros, contagem, destaques e paginação. Usar 24 cartões por padrão e termo de até 100 caracteres. Proposta M1 de ordenação por data de publicação decrescente, empatada por ID crescente.
- A busca por título aceita acentos ausentes. O navegador mantém consulta e filtro na URL. A seleção vazia mantém a navegação disponível. A série exige ao menos um episódio elegível. Episódios são ordenados por temporada, número e ID.
- `GET /title/{slug}` devolve a mesma indisponibilidade para ausência ou retirada. A ficha omite controles de opções ausentes. Detalhes recebem somente referências já aprovadas para a leitura. Nenhuma página compartilhada inclui localização temporária de reprodução.
- `POST /playback/{asset}/authorize` reavalia a elegibilidade, registra a versão e usa `Cache-Control: private, no-store`. Autorizações, expirações e URLs de mídia dependem da prova de conceito de M3.
- O renderer trata nomes, sinopses, textos alternativos e créditos como texto. A camada de leitura aceita referências relativas geradas pela aplicação ou destinos HTTPS autorizados para cada ambiente.

## Exemplos sintéticos

Os cartões e a arte originais de teste estão em [tests/fixtures](../tests/fixtures). A arte é uma imagem PNG de faixas geométricas criada para os testes. Usar `estacao das orquideas` na busca, `/title/estacao-das-orquideas` no link direto e o ID `fixture-estacao` em favoritos. M1 deve confirmar o foco no título da ficha, a restauração do foco ao voltar e a remoção do favorito quando a obra perder elegibilidade. Esses exemplos usam apenas o perfil de teste.

# CINE-001 · Fundação reproduzível

**Marco** · M0. **Branch local** · `foundation/laravel-docker`. **Base auditada** · `1d8e9e53948234285c36dba0a474981ac51f54c1`.

A base coincide com a revisão auditada. A reconciliação encontrou zero IDs incluídos, alterados ou excluídos. O protótipo foi executado em worktree destacado com Node 24.20.0, npm 11.19.0, Playwright 1.62.1 e Chromium 151.0.7922.34. Em 17/12/2026 passaram os 3 testes de catálogo e os 6 testes de navegador, sem falhas ou ignorados.

## Inventário e exclusões

| Grupo | Títulos | Destino |
|---|---:|---|
| Com vídeo | 5 | Revisão técnica, editorial e de direitos. |
| Sem vídeo e com arte pendente | 7 | Isolamento e revisão da origem ou substituição. |
| Demais fichas sem vídeo | 263 | Referência com elegibilidade bloqueada. |
| Total | 275 | 116 séries dentro do total. |

Os candidatos são `spring`, `wing-it`, `charge`, `coffee-run` e `llamigos`. As artes pendentes explícitas são de `farol`, `neon`, `inverno`, `lado`, `orbita`, `mare` e `poeira`. Spring e Charge têm alegações de licença e atribuições de origem próprias para as adaptações de legenda. Editorial e direitos são responsáveis pela revisão individual dos registros.

| Arquivos de referência | Quantidade |
|---|---:|
| Pôsteres, fundos e artes de destaque | 557 |
| Vídeos principais e clipe de destaque | 6 |
| Legendas | 5 |
| Fontes e textos de licença | 5 |
| Ícone legado e imagens de referência | 10 |
| Total | 583 |

O registro restrito relaciona ID, slug, destino, bloqueio, responsável, versão da revisão, origem declarada, hash SHA-256, alegação de licença, crédito e referência. Gere o arquivo local com o procedimento do [README](../README.md). As alegações preservam a informação histórica para análise. A decisão de liberação ainda está pendente para as 275 fichas.

A lista de build exclui o HTML legado, `assets/`, `references/`, os documentos, o inventário e segredos do host. O pacote público M0 contém o front controller, CSS compilado e o manifesto de build. O Nginx entrega diretamente apenas o CSS versionado. Os exemplos sintéticos são separados no alvo de testes. A verificação `scripts/check-package.sh` inspeciona as imagens e compara os hashes dos assets que o Laravel referencia com os que o Nginx entrega.

## Decisões e preparação de M1

- [ADR-001 · Laravel, Blade, Alpine CSP e Compose](adr/001-laravel-blade-compose.md)
- [ADR-002 · Mídia independente](adr/002-midia-independente.md)
- [ADR-003 · Elegibilidade e segregação](adr/003-elegibilidade-acervo.md)
- [Contrato de leitura e exemplos sintéticos](contrato-leitura-m1.md)
- [Limitações para escolher o VOD](vod-m0.md)

## Ambiente verificado

Docker Engine 29.10.2 e Compose 5.8.1 em GNU/Linux amd64. As imagens estão fixadas por digest. A aplicação usa Laravel 13.48.0, PHP 8.4.29 e phpredis 6.3.0. A topologia usa Nginx 1.30.9, PostgreSQL 18.7 e Redis 8.12.2. O build usa Node 24.24.0 e Vite 8.4.4. A configuração de produção é avaliada com o Compose base e o override de produção, usando valores de teste somente para resolver a configuração.

## Resultado local em 17/12/2026

| Aceite | Resultado observado |
|---|---|
| A01 · T01 | A revisão inicial coincide com a auditada. O inventário reconciliou 275 IDs, 583 arquivos e zero versões liberadas. |
| A02 · T02 · M0 | Os 3 casos sintéticos passaram. A seleção fica vazia com zero, preserva o único elegível e mantém a ordem editorial com vários, descartando duplicatas e `farol`. A inspeção confirmou as exclusões nas imagens de execução. A retirada durante a navegação e o foco serão verificados em M1. |
| A03 · T03 · M0 | Duas inicializações no mesmo projeto descartável preservaram a chave, a sentinela, as migrações e os hashes das dependências PHP e dos assets Vite. Cada rodada passou com 2 testes PHP e 3 HTTP, sem falhas ou ignorados. Ao parar o FPM, a sonda reportou HTTP 502. Após o retorno do serviço, os 3 testes HTTP voltaram a passar. |

A resposta dinâmica foi verificada em `http://web:8080/__cine/verify`. O build local usa o SHA da revisão de partida. As mudanças da fundação estão na árvore de trabalho. A rodada efêmera identifica as imagens executadas da aplicação (`sha256:59543320eea204154c80f8ae5fdf91ee37789a07e9d457c9b083721543175d87`) e do Nginx (`sha256:07c04943ad06f610d9f37f32c9581826c25415566eb1160d47535674244f984f`). App e Nginx apresentaram os mesmos hashes do CSS e do manifesto. Os registros locais ficam em `.local/evidence/`. A CI gera artefatos separados para a regressão histórica e a aplicação integrada.

Durante a implementação, o primeiro build detectou incompatibilidade entre a versão simulada pelo Composer e as dependências resolvidas. O ajuste fixou a plataforma no PHP 8.4.29 da imagem. A verificação integrada também identificou a configuração incompleta de middleware e exceções do Laravel e avisos de permissões no Pest. A rodada acima usa as configurações corrigidas.

ESLint, Pint, Larastan, auditorias npm e Composer, actionlint e a resolução da composição de produção com valores fictícios passaram no ambiente local. O workflow ainda precisa rodar no GitHub, e o aceite de M0 depende da revisão das evidências.

A sonda também recusou uma execução sem URL base e um servidor estático com o HTML da revisão histórica. O perfil de desenvolvimento entregou o cliente e o CSS do Vite. Após encerrá-lo, a página voltou a referenciar o CSS compilado.

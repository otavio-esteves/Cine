# Cine — Plano de desenvolvimento

**Versão 1.1 · 17/12/2026 · MVP 0.1 · Proposta para implementação**

[Repositório](https://github.com/otavio-esteves/Cine) · [Revisão examinada](https://github.com/otavio-esteves/Cine/commit/1d8e9e53948234285c36dba0a474981ac51f54c1) · [Primeira entrega](#14-primeira-entrega) · [Matriz de aceite](#15-matriz-de-aceite)

O Cine disponibilizará filmes e séries autorais ou licenciados em uma aplicação web de vídeo sob demanda. O público poderá explorar o catálogo e assistir sem cadastro. A equipe editorial controlará a ingestão, a revisão, a publicação e a retirada de cada obra.

**Próxima ação — abrir CINE-001.** Preservar o protótipo, inventariar o acervo e levantar o ambiente Docker. A primeira entrega termina quando outra pessoa conseguir reproduzir o ambiente e verificar qual aplicação foi testada. A publicação externa depende das evidências de M4.

Esta edição consolida os 12 achados da auditoria de 17/12/2026. Os comportamentos, arquivos, comandos e metas descritos a seguir são especificações de trabalho. O estado observado do protótipo está delimitado na seção 2. O plano usa M0 a M6 para os marcos, RF para requisitos funcionais, A para achados, T para testes e ADR para registros de decisão arquitetural. Nenhum marco foi declarado concluído nesta revisão.

## 1. Escopo e decisões de produto

O MVP prioriza uma experiência de reprodução confiável, mesmo com um catálogo pequeno. A paridade com o protótipo será avaliada pela navegação, aparência, acessibilidade, créditos e comportamento do player. A quantidade de fichas públicas dependerá das aprovações editoriais.

| ID | Requisito | Resultado verificável |
|---|---|---|
| RF-01 | Catálogo público | Listar e paginar apenas obras elegíveis. Exibir um estado vazio útil quando a seleção estiver vazia. |
| RF-02 | Detalhes | Apresentar título, sinopse, ano, duração aplicável, categoria, créditos, classificação quando aplicável, capa, episódios elegíveis e trailer opcional. |
| RF-03 | Busca e filtros | Buscar por título, aceitar termos sem acentos, filtrar por categoria e manter paginação, histórico e foco. |
| RF-04 | Reprodução | Reproduzir HLS com início, pausa, volume, avanço, retomada, tela cheia, legendas, teclado, toque e qualidade conforme suporte. |
| RF-05 | Edição | Criar, ordenar, revisar, publicar e retirar obras, temporadas e episódios conforme permissões. |
| RF-06 | Ingestão | Fazer upload direto, acompanhar processamento, reconciliar eventos e exigir revisão técnica antes da publicação. |
| RF-07 | Biblioteca local | Preservar favoritos, preferência de legendas e progresso válidos no dispositivo. Oferecer limpeza local. |
| RF-08 | Administração | Exigir conta individual ativa, segundo fator confirmado, autorização por ação e trilha de auditoria. |
| RF-09 | Direitos | Comprovar a autorização de cada versão exibida e interromper novas autorizações após revogação ou vencimento. |
| RF-10 | Operação | Demonstrar ambiente reproduzível, monitoramento, proteção da origem, restauração, reversão de versão e custo medido. |

**Decisão proposta para o MVP.** Fichas públicas devem oferecer conteúdo reproduzível. Fichas “em breve” ficam fora da primeira entrega. Uma futura inclusão exigirá estado editorial específico, artes autorizadas e interface sem comando de reprodução.

**Evolução opcional.** Contas de espectadores, perfis, sincronização, recomendações, aplicativos móveis e de TV, API pública, localização avançada, pagamentos, anúncios, DRM comercial, transmissões ao vivo e recursos sociais dependem de decisão própria. O painel administrativo integra o MVP desde M2.

## 2. Acervo e migração

### 2.1 Referência conhecida

A auditoria consultou partes do código da revisão `1d8e9e5`. O [catálogo original](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/assets/catalog.js#L1-L277) contém 275 IDs distintos. Há 116 registros classificados como série, já contados no total. O protótipo usa HTML, CSS e JavaScript, arquivos MP4 locais e legendas WebVTT.

| Grupo exclusivo na revisão examinada | Quantidade | Tratamento inicial |
|---|---:|---|
| Com campo de vídeo | 5 | Revisar arquivo, créditos, legendas, licenças e qualidade. Manter bloqueado até aprovação. |
| Sem vídeo, com arte marcada como pendente | 7 | Isolar as artes e localizar a prova de uso ou uma substituição aprovada. |
| Demais fichas sem vídeo | 263 | Preservar o registro para referência. A ausência de marcação não comprova licença. |
| **Total** | **275** | **Reconciliar por ID antes e depois da importação.** |

As sete pendências são `farol`, `neon`, `inverno`, `lado`, `orbita`, `mare` e `poeira`. Os cinco candidatos com vídeo são `spring`, `wing-it`, `charge`, `coffee-run` e `llamigos`. Conferir as atribuições das adaptações de legendas separadamente, inclusive as de Spring e Charge. A auditoria identificou os registros, sem certificar licenças ou integridade dos arquivos.

### 2.2 Procedimento de migração

1. Confirmar o SHA de partida e criar uma branch de trabalho, por exemplo `foundation/laravel-docker`. Se o SHA diferir da referência, demonstrar inclusões, alterações e exclusões. Guardar a contagem anterior para comparação.
2. Preservar o protótipo na revisão de origem. Executar sua suíte isoladamente. Restringir o acesso à cópia de trabalho do inventário. A exclusão de um arquivo do novo pacote não altera cópias já públicas ou o histórico do Git.
3. Gerar um registro por título com ID legado, tipo, slug, destino, motivo de bloqueio e responsável pela revisão. Relacionar cada vídeo, clipe, pôster, fundo, fonte e legenda à versão, origem, hash, licença, crédito e referência documental. Guardar provas em área restrita.
4. Separar o acervo de referência dos exemplos autorizados de desenvolvimento. Criar o pacote público por uma lista explícita de versões liberadas. Excluir originais, catálogo bruto, diretórios de referência e arquivos pendentes do contexto de build e dos artefatos de produção. Revisar separadamente eventual exposição anterior com o titular do repositório.
5. Implementar importação repetível com chave legada única, simulação antes de gravar, relatório de divergências e transação por unidade consistente. Reexecutar sem duplicar registros, desfazer decisões editoriais ou reativar versões revogadas.
6. Migrar primeiro o contrato de leitura, depois a interface e o fluxo editorial. Comparar funcionalidades com dados autorizados. Preservar a revisão anterior para reversão, sem reintroduzir conteúdo bloqueado. Não reescrever o histórico nem publicar automaticamente.

### 2.3 Destaques e coleções

O [carrossel legado](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/assets/cine.js#L166-L181) lê o nome de um destaque que pode ter deixado de existir. Uma reprodução isolada confirmou a falha ao retirar `farol`. Em M0, cobrir o caso com dados sintéticos. Em M1, repetir no navegador pela aplicação integrada.

A ordem editorial deve ser cruzada com o conjunto elegível antes de calcular posição, rótulos, imagens e temporizadores. Descartar referências ausentes ou repetidas. Aplicar a mesma regra às coleções, recomendações e listas locais.

| Itens válidos | Comportamento |
|---:|---|
| 0 | Ocultar a área de destaque, cancelar rotação e manter o catálogo navegável. |
| 1 | Mostrar o item sem rotação, indicadores ou controles de avanço. |
| 2 ou mais | Permitir pausa e navegação por teclado e toque. Respeitar redução de movimento. |
| Retirada durante a navegação | Cancelar carregamentos obsoletos, recalcular o índice, mover o foco para um elemento válido e tratar novamente o total. |

## 3. Arquitetura e tecnologias

Adotar um monólito modular Laravel. O PHP atende páginas, sessões, edição, metadados e autorização de reprodução. O navegador envia o original ao serviço autorizado e recebe os segmentos de vídeo pela rede de distribuição. Manter originais e metadados exportáveis sob controle do titular.

```mermaid
flowchart TD
    U["Visitante"] --> B["CDN e WAF do site"]
    E["Editor"] --> B
    B --> N["Nginx da origem"]
    N --> L["Laravel e Blade"]
    L --> P[("PostgreSQL")]
    L --> R[("Redis")]
    R --> W["Worker"]
    W --> P
    E -->|Upload autorizado| V["Serviço de vídeo"]
    L -->|Autorizações| V
    V -->|Evento assinado| B
    W -->|Reconciliação e retirada| V
    U -->|Reprodução HLS| D["CDN de vídeo"]
    D --> V
```

O diagrama mostra responsabilidades lógicas. Um fornecedor pode reunir ingestão, transcodificação, armazenamento de derivados e CDN. O agendador verifica licenças, tarefas pendentes e reconciliações. O fluxo de restauração também requer a cópia independente dos originais e o registro de revogações da seção 11.

| Camada | Decisão inicial | Condição de uso |
|---|---|---|
| Aplicação | Laravel 13, PHP 8.4, PHP-FPM e OPcache | Fixar a revisão compatível e atualizada no primeiro build. Medir antes de considerar Octane. |
| Interface | Blade, CSS existente, Alpine.js com build CSP e módulos JavaScript | Preservar componentes e usar interações locais. Introduzir SPA ou TypeScript apenas com benefício demonstrado. |
| Compilação | Vite e Node LTS | Node limitado ao desenvolvimento, build e testes. Entregar arquivos versionados. |
| Vídeo | HTML5, HLS nativo, hls.js e WebVTT | Provar o fluxo completo no fornecedor escolhido. |
| Dados | PostgreSQL | Fonte de verdade de catálogo, versões, decisões, eventos e tarefas duráveis. |
| Estado de execução | Redis e Laravel Queue | Separar políticas de memória e persistência de cache, sessões e filas. |
| Identidade | Fortify, sessões e Policies | Painel Blade com provisionamento controlado e MFA obrigatório. |
| Infraestrutura | Nginx, Docker Engine e Compose v2 | Compose próprio para o ambiente local e eventual host único. Debian como referência. |
| Mídia e borda | Objetos compatíveis com S3, VOD gerenciado, CDN, WAF e proteção DDoS | Seleção por prova de conceito, cobertura, contrato e custo. |
| Qualidade | Pest, Pint, PHPStan/Larastan, ESLint, Playwright e k6 | Validar compatibilidade em M0 e separar os resultados por alvo. |
| Entrega e operação | GitHub Actions, registro OCI, logs, métricas e alertas | Promover imagens por digest. Adotar rastreamento distribuído quando necessário. |

**Módulos.** Identity administra usuários e sessões. Catalog mantém obras, episódios e publicação. Media controla arquivos, versões, ingestão e direitos. Playback autoriza a entrega. Library mantém a lista e o progresso local. Administration organiza os fluxos editoriais. Operations concentra saúde, alertas, tarefas e recuperação.

Usar convenções Laravel, validação em Form Requests, autorização por Policies e ações de domínio para operações transacionais. Evitar duplicar configuração e abstrações sem necessidade. A extração de serviços exige gargalo medido, contrato explícito e custo operacional justificado.

## 4. Docker e ambiente reproduzível

### 4.1 Serviços e arquivos de M0

| Serviço | Execução | Isolamento e persistência |
|---|---|---|
| `web` | Nginx com raiz exclusiva em `public/` | Porta local vinculada a `127.0.0.1`. Em produção, ingresso conforme seção 10. |
| `app` | PHP-FPM e Laravel | Rede interna. Sem mídia persistente. Compartilha a revisão de assets com o Nginx. |
| `db` | PostgreSQL | Volume nomeado no desenvolvimento. Em produção, banco próprio ou gerenciado com backup externo. |
| `redis` | Cache, filas e sessões locais | Privado. Separar instâncias em produção quando houver risco de descarte ou falha correlacionada. |
| `worker` | Consumidor de fila | Mesma imagem da aplicação, com limites de tempo, memória, repetição e encerramento controlado. |
| `scheduler` | Agendador Laravel | Instância única ou exclusão distribuída para tarefas que não podem se sobrepor. |
| `assets`, `e2e` e `mail` | Vite, testes de navegador e correio de teste | Perfis de desenvolvimento e teste. Correio opcional. Excluir os três do ambiente público. |

Produzir em M0 os seguintes arquivos, mantendo um único procedimento de instalação.

| Caminho previsto | Responsabilidade |
|---|---|
| `Dockerfile` e `.dockerignore` | Build em estágios, dependências por lockfile, imagens enxutas e exclusão de segredos, vídeos, material restrito e arquivos do host. |
| `compose.yaml` | Serviços, redes privadas, volumes, limites e verificações de saúde. |
| `compose.override.yaml` | Ajustes locais, montagens de código, portas e atualização de assets durante o desenvolvimento. |
| `compose.production.yaml` | Imagens por digest, redes e serviços efetivos de produção, sem dependência do arquivo local. |
| `docker/nginx/default.conf` e `docker/php/php.ini` | Raiz pública, encaminhamento controlado ao PHP-FPM, limites de recursos e OPcache. |
| `.env.example` | Variáveis documentadas, sem segredos. Distinguir configurações locais, de CI e de execução pública. |
| `scripts/bootstrap.sh` e `scripts/test-integrated.sh` | Entrada única para instalação e para verificação integrada. Recusar execução destrutiva em ambiente compartilhado. |
| `.github/workflows/ci.yml` e `README.md` | Executar os mesmos contratos da instalação limpa e descrever diagnóstico e atualização. |

### 4.2 Contrato de inicialização

Os comandos abaixo são a interface que M0 deve entregar. Executá-los na raiz do futuro projeto, após criar os scripts. O host precisa de Git, Bash, Docker Engine e Compose compatível. O README deve registrar versões mínimas verificadas.

```bash
bash scripts/bootstrap.sh
docker compose ps
bash scripts/test-integrated.sh

# Repetir no mesmo ambiente para verificar a preservação do estado
bash scripts/bootstrap.sh
bash scripts/test-integrated.sh
```

O script de inicialização deve cumprir esta sequência.

1. Conferir dependências, diretório, perfil local e espaço disponível. Criar `.env` a partir do exemplo somente se faltar. Validar a composição sem imprimir valores sensíveis.
2. Construir imagens e instalar dependências nos estágios apropriados, com `composer.lock` e `package-lock.json` versionados. Fixar versões de PHP, PostgreSQL, Redis, Nginx, Node e demais imagens. Proibir `latest` em entregas.
3. Iniciar banco e Redis, aguardar prontidão com prazo definido e executar a inicialização da aplicação em contêiner temporário. Gerar `APP_KEY` somente em ambiente novo sem chave. Se já houver dados dependentes de uma chave perdida, interromper e recuperar a original.
4. Executar migrações pendentes uma vez. Semear somente exemplos autorizados em ambiente local, por chave estável. Iniciar aplicação, Nginx, worker e agendador. Aguardar a prontidão interna e confirmar uma resposta dinâmica pelo Nginx.
5. Informar URL local, revisão, estado dos serviços e instrução de diagnóstico. Em caso de falha, devolver código diferente de zero e preservar o volume. Evitar rotinas que removam volumes ou recriem a base.

**Prova de repetição.** Após a primeira execução, gravar um registro sentinela na base local descartável de validação. Após a segunda, verificar o registro, a ausência de duplicatas, a continuidade da chave sem imprimi-la, as migrações e as versões fixadas. Usar base separada para testes que recriam tabelas.

### 4.3 Produção

Usar explicitamente `compose.yaml` e `compose.production.yaml`, sem o arquivo de desenvolvimento. Validar a configuração final com `docker compose -f compose.yaml -f compose.production.yaml config --quiet` e revisar separadamente as portas, redes, montagens, perfis e imagens resolvidas em ambiente protegido. Remover serviços locais que tenham equivalentes gerenciados.

Executar aplicação e workers sem privilégios, com permissões mínimas, sistema de arquivos somente leitura onde viável, diretórios graváveis delimitados, limites de recursos e rotação de logs. Proibir modo privilegiado, socket Docker no aplicativo, montagem do código do host e segredos em camadas. Distribuir credenciais em execução com escopo por serviço.

Compose próprio é a opção inicial para manter os mesmos contratos de Nginx, PHP e filas. Registrar a decisão sobre Sail em ADR-001. A VPS Hostinger KVM2 é candidata a homologação e, após medição, a uma primeira implantação pequena. Alta disponibilidade entre hosts exige outro desenho de infraestrutura.

## 5. Modelo de dados e publicação

### 5.1 Contrato de leitura para M1

Definir em M0 o formato mínimo que a primeira tela consumirá. Em M1, fornecer dados de teste aprovados e a consulta paginada. Em M2, conectar o fluxo editorial ao mesmo contrato, validando as regras com dados persistidos. Confirmar as limitações do VOD antes de congelar as tabelas de ingestão.

| Resposta | Campos essenciais | Invariante |
|---|---|---|
| Cartão | ID público estável, slug, nome, tipo, ano, categorias, arte aprovada e texto alternativo | A obra passou pelo filtro de elegibilidade antes da paginação. |
| Página | Itens, página atual, limite e próxima página | Ordenação estável com desempate por ID. Contagens incluem apenas itens elegíveis. |
| Detalhes | Cartão, sinopse, créditos, classificação, duração aplicável, trailer e episódios liberados | Campos opcionais ausentes não geram comandos vazios. |
| Reprodução | Identificador da versão, expiração, localização temporária e faixas permitidas | Emitir sob demanda após nova decisão de acesso. Nunca embutir tokens em páginas compartilhadas. |

### 5.2 Persistência e integridade

O PostgreSQL guarda referências, decisões e metadados. Arquivos audiovisuais permanecem no armazenamento especializado. Nomes de tabelas são propostas para as migrações.

| Estrutura | Campos e restrições essenciais |
|---|---|
| `users`, papéis e sessões | E-mail normalizado único, senha protegida pelo framework, verificação, estado, confirmação de MFA, papéis e versão de sessão para invalidação. |
| `titles`, `categories` e `category_title` | ID, ID legado único quando informado, slug único, tipo filme ou série, título, sinopse, ano, classificação, estado, revisão, data de publicação e vínculo de categoria sem duplicidade. |
| `seasons` e `episodes` | Temporada única por série e número. Episódio único por temporada e número, com título, sinopse, ordem, estado e revisão próprios. |
| `media_assets` | Chaves externas para título e episódio com exatamente uma preenchida. Finalidade, como principal, trailer, destaque, imagem ou legenda, e identificador lógico estável. |
| `asset_versions` | Arquivo lógico, número único de versão, hash, referência do original, provedor, ambiente, ID externo, duração em ms, estado técnico, revisão de qualidade e datas. |
| `images` e `subtitle_tracks` | Vincular à versão da arte ou faixa. Registrar dimensões, tipo e texto alternativo, ou idioma, formato e versão de vídeo compatível. |
| `media_rights` e créditos | Versão exata, titular, licença ou autorização, prova restrita, atribuição, usos, territórios, início e fim de vigência quando aplicáveis, situação, revisor, data e motivo. |
| `publications` e `publication_assets` | Revisão editorial e conjunto explícito de versões. Um único conjunto ativo por destino e no máximo uma mídia principal ativa por filme ou episódio. |
| `ingestions`, `webhook_receipts` e `outbox` | Tentativa de ingestão, ambiente, ativo, evento quando disponível, efeito lógico, situação, tentativas, próxima execução e erro resumido. |
| `revocations` e `audit_events` | Recurso e versão, ator humano ou serviço, ação, motivo, horário UTC, resultado, correlação, confirmação externa e estado da retirada. |
| `playback_progress` e `watchlist_entries` | Somente em M5. Chaves únicas por usuário e versão de mídia ou título. Posição em ms, data e política de retenção. |

Usar chaves externas, restrições de unicidade, índices parciais ou equivalentes transacionais para a versão ativa. Indexar publicação, vigência, relações, identificadores de provedor por ambiente e tarefas pendentes. Validar planos de consulta, paginação e carregamento de relações antes de acrescentar índices de busca. Nenhum ID concede permissão.

### 5.3 Decisão de visibilidade

| Recurso | Condição para oferecer ao público | Comportamento se deixar de cumprir |
|---|---|---|
| Filme | Revisão publicada, ficha e artes obrigatórias aprovadas, vídeo principal pronto, qualidade aceita e licenças válidas no contexto do pedido | Retirar da seleção e bloquear novas autorizações. |
| Série | Ficha e artes aprovadas, série publicada e pelo menos um episódio elegível em temporada visível | Ocultar a série ao perder o último episódio disponível. |
| Episódio | Série e temporada liberadas editorialmente, revisão publicada e mídia principal elegível | Ocultar o episódio e recalcular a série. Preservar episódios independentes ainda válidos. |
| Material opcional | Versão autorizada para uso, contexto e período, compatível com a revisão publicada | Remover o componente. Se for necessário para a licença, acessibilidade ou integridade da obra, suspender a oferta afetada. |

Aplicar a mesma política ao catálogo, busca, contagens, links diretos, favoritos, player e renovação. Calcular primeiro a elegibilidade dos episódios com base no estado editorial dos pais. Depois agregar a visibilidade da série. Dessa forma o cálculo não depende de uma referência circular.

### 5.4 Mudanças de estado

- **Editorial** — rascunho → em revisão → publicado → retirado. Uma republicação exige nova validação explícita.
- **Mídia** — aguardando upload → recebida → em processamento → pronta ou falha. O aceite técnico registra a versão verificada. Desativação e eliminação respeitam a política de retenção.
- **Direitos** — pendente → aprovado ou rejeitado. Um direito aprovado pode vencer ou ser revogado. Conferir vigência a cada decisão, mesmo com o agendador indisponível.
- **Substituição** — criar nova versão pendente. Manter a anterior apenas enquanto permanecer autorizada e compatível. Uma troca de arquivo ou de legenda exige revisão da nova versão. Um evento técnico jamais publica sozinho.

Na transação de publicação, bloquear ou comparar a revisão atual do destino e das autorizações relevantes, revalidar todas as versões selecionadas, trocar o conjunto ativo e registrar auditoria e tarefas duráveis. Uma revogação confirmada prevalece sobre revisões antigas e eventos atrasados. O bloqueio se aplica também às autorizações armazenadas em cache. Testar as duas ordens de conclusão de operações concorrentes.

## 6. Interface, rotas e continuidade no navegador

### 6.1 Rotas previstas

| Método e caminho | Contrato |
|---|---|
| `GET /` e `GET /search` | Catálogo, destaques, busca e filtros validados. Impor limite por página e tamanho máximo de consulta. |
| `GET /title/{slug}` | Ficha pública elegível. Responder com indisponibilidade genérica para título ausente ou retirado. |
| `GET /watch/{slug}` e `GET /watch/{slug}/episodes/{episode}` | Validar relação entre obra e episódio, seleção pública e acesso atual. |
| `POST /playback/{asset}/authorize` | Emitir ou renovar acesso temporário após validar publicação, versão e restrições. Suportar visitante sem conta. Resposta privada sem armazenamento. |
| `POST /admin/titles` e `PATCH /admin/titles/{id}` | Criar e editar com Policy, validação e verificação da revisão. Aplicar a mesma regra ao CRUD de temporadas e episódios. |
| `POST /admin/titles/{id}/publish` e `POST /admin/titles/{id}/withdraw` | Publicar ou retirar com autorização, auditoria e transação. Repetir por episódio quando aplicável. |
| `POST /admin/media` e `POST /admin/rights/{id}/revoke` | Iniciar ingestão vinculada ao destino ou revogar autorização com motivo e rastreamento. |
| `POST /webhooks/media/{provider}` | Receber eventos de fornecedor habilitado conforme seção 8. |
| `GET /up` e prontidão interna | Verificar processo publicamente sem expor detalhes. Verificar dependências essenciais apenas na rede interna. |
| `PUT /me/progress/{asset}` | Reservada a M5. Permanece desativada no MVP. |

Usar proteção CSRF nos fluxos web que alteram estado. A página compartilhada não pode conter segredos, token CSRF individual ou sessão de outra pessoa. Obter o contexto de sessão necessário em resposta privada, ou deixar a página correspondente fora do cache compartilhado. Distinguir entrada inválida, ação proibida, conflito de revisão e indisponibilidade temporária. Nunca liberar acesso quando uma dependência de autorização falhar.

### 6.2 Migração da interface

Organizar layouts, componentes, catálogo, player e painel em Blade. Preservar o CSS e separar módulos de busca, navegação, carrossel, persistência e vídeo. Usar Alpine CSP para estado local. Renderizar dados editoriais com escape contextual Blade e, no navegador, usar `textContent` para texto. Eliminar a interpolação de metadados em `innerHTML`. Validar esquema e destinos de links e referências de mídia independentemente do escape.

Homologar navegação por teclado, restauração de foco, avisos acessíveis, contraste, redução de movimento, legendas e demais critérios WCAG 2.2 AA aplicáveis. Testar nomes e créditos com aspas, acentos, `<`, `>` e `&` no carrossel, busca, ficha, painel e player. A apresentação deve ser literal, sem interpretar marcação.

### 6.3 Links e estado legado

Os [fragmentos antigos](https://developer.mozilla.org/en-US/docs/Web/URI/Reference/Fragment) são processados pelo navegador. Implementar na entrada do site um módulo pequeno que aceite rotas legadas conhecidas, valide os argumentos e resolva apenas destinos internos elegíveis. Substituir a entrada do histórico sem criar ciclos. URL desconhecida ou ficha retirada deve levar a um estado seguro e navegável.

| Entrada | Migração ou teste |
|---|---|
| `#titulo/spring` | Resolver o ID legado e abrir a ficha canônica se aprovada. Testar também título bloqueado. |
| `#explorar?colecao=suspense` | Traduzir para o filtro correspondente, manter o foco e testar o botão Voltar. |
| `cine.list` | Preservar IDs válidos e ordem, remover duplicações na apresentação e resolver favoritos além da primeira página. |
| `cine.viewing` | Manter o formato legado em segundos no MVP. Ler posição, duração, conclusão e data. Validar limites e compatibilidade com a versão do vídeo. |
| `cine.captions` | Preservar a preferência booleana. Reaplicar quando existir faixa aprovada. |

Isolar a leitura em um adaptador. Tratar armazenamento indisponível, JSON inválido, posição fora dos limites e troca de montagem do filme. Uma mudança futura para milissegundos usará esquema versionado e conversão única. Provar que 19 s resultam em 19.000 ms e que a repetição conserva 19.000 ms. Validar a nova gravação antes de descartar a anterior.

O [armazenamento local](https://developer.mozilla.org/en-US/docs/Web/API/Window/localStorage) depende de protocolo, host e porta. Manter a origem quando possível. Se mudar, oferecer exportação e importação voluntárias, limitadas aos campos previstos, quando a origem anterior ainda estiver disponível. Caso contrário, avisar sobre a perda de continuidade antes da mudança. Não enviar o histórico local automaticamente ao servidor.

## 7. Identidade, autorização e privacidade

### 7.1 Acesso administrativo

Desabilitar cadastro público no Fortify e verificar a lista efetiva de rotas. Provisionar o primeiro administrador por procedimento interno de uso controlado, sem senha padrão. Criar as demais contas por convite individual com validade limitada. Antes da confirmação de MFA, permitir somente operações mínimas de ativação e recuperação.

| Papel lógico | Ações autorizáveis por Policy |
|---|---|
| Editor | Criar rascunhos, alterar metadados e iniciar uploads para os destinos permitidos. |
| Revisor | Conferir créditos, documentos, vigência, restrições e qualidade por versão. |
| Publicador | Ativar revisões elegíveis e retirar conteúdo. |
| Responsável por direitos | Revogar usos, bloquear versões e acompanhar a confirmação da retirada. |
| Administrador de identidade | Provisionar contas, gerenciar papéis e encerrar sessões. |

Atribuir explicitamente as permissões necessárias por pessoa. Registrar acúmulos de papéis. O servidor confere conta ativa, segundo fator confirmado, autenticação da sessão, papel, ação e recurso em cada operação protegida. Exigir nova confirmação para alterações sensíveis de identidade e recuperação.

Regenerar a sessão no login, usar cookies Secure, HttpOnly e SameSite apropriado, limitar tentativas e invalidar sessões na desativação, perda de papel ou recuperação. Manter códigos de recuperação de uso único e auditar sua substituição. Testar logout, redefinição de senha, segundo fator incompleto, conta suspensa e tentativa de ação direta por papel sem permissão.

### 7.2 Proteção e minimização de dados

Usar consultas parametrizadas, validação de entradas, limites por ação, origem confiável para links, política de segurança de conteúdo (CSP) sem `unsafe-eval` e configuração de depuração desligada em produção. Separar credenciais e dados por ambiente. Proteger chaves de sessão, MFA e VOD com escopo mínimo, rotação e recuperação ensaiada. Exigir MFA também no repositório e nos provedores.

Antes de ativar cada coleta, registrar finalidade, campos, responsável, destinatários, acesso, prazo, exclusão e tratamento das cópias de segurança. Aplicar a regra desde o primeiro visitante. Usar dados sintéticos fora de produção.

| Conjunto | Política inicial | Prova necessária |
|---|---|---|
| Favoritos e progresso | Armazenar no dispositivo e oferecer limpeza por decisão do visitante. | Limpeza funcional e ausência de sincronização automática. |
| Telemetria do player | Preferir métricas agregadas por região ampla, navegador e modo. | Inspeção de campos, retenção aprovada e expurgo demonstrado. |
| Logs de aplicação, CDN e VOD | Excluir tokens, URLs assinadas, cookies, credenciais e consultas sensíveis. Restringir acesso. | Amostra higienizada em todas as camadas e teste de descarte. |
| Contas administrativas, auditoria e provas | Segregar documentação, limitar acessos e preservar registros necessários à revisão e recuperação. | Matriz de responsáveis, prazo e fluxo de desativação, exportação ou exclusão aplicável. |

Manter uma matriz do [OWASP ASVS 5.0.0](https://asvs.owasp.org/) até o nível 2. Para cada requisito, registrar ID com versão, aplicabilidade, controle, teste, resultado, evidência, responsável e data. Justificar itens inaplicáveis. Revisar pendências em cada marco e reavaliar antes de liberar contas de espectadores.

## 8. Ingestão e processamento de vídeo

### 8.1 Prova de conceito

Comparar Cloudflare Stream, Mux, Bunny Stream ou uma solução equivalente com MediaConvert, S3 e CloudFront. Em M0, levantar limites de retirada e eventos. Em M2, validar o contrato de integração. Em M3, testar com um curta autorizado, um clipe, uma imagem e uma faixa WebVTT. Usar ambiente separado e gasto aprovado.

| Critério eliminatório | Evidência esperada |
|---|---|
| Controle de entrega | Permissões por versão, acesso temporário, validade, renovação, retirada medida e comportamento de sessões antigas. |
| Processamento | Estados, assinatura de eventos, identificação, política de reentrega e consulta do estado atual. |
| Compatibilidade | Reprodução no Brasil e nas demais regiões-alvo, HLS, legendas, variantes, CORS e CSP. |
| Continuidade | Preservação independente de originais, exportação de metadados, recuperação e substituição do provedor. |
| Contrato | Usos autorizados, tratamento de dados, suporte, cotas, capacidade reservável, SLA e custos de entrada, armazenamento, entrega e excedentes. |

Registrar a comparação e a decisão em ADR. Se um uso exigir retirada mais rápida do que o fornecedor consegue comprovar, bloquear esse uso. Manter FFmpeg fora do fluxo HTTP. Qualquer processamento próprio futuro deve operar isolado e com limites.

### 8.2 Fluxo de ingestão

1. Validar a permissão do editor, destino, uso pretendido, origem do conteúdo e cota. Criar uma tentativa associada a uma versão imutável e ao ambiente.
2. Emitir autorização temporária de upload direto, restrita ao destino. Limitar tamanho, duração e formatos. O material permanece privado desde o recebimento. Validar o arquivo efetivo, preservar o original autorizado e verificar a integridade da cópia.
3. Receber o evento pelo endereço público protegido. Conferir fornecedor, ambiente, assinatura do corpo original e janela de validade conforme o protocolo oficial. Limitar a exceção de CSRF à rota de integração necessária. Um evento inválido não altera mídia.
4. Registrar a recepção e a tarefa pendente na mesma transação durável. Confirmar o recebimento somente após persistir. Para duplicata válida já registrada, reconhecer sem repetir o efeito.
5. Após o commit, despachar a tarefa. O worker consulta o estado atual quando necessário, confere a versão ativa da tentativa e aplica a mudança permitida. O agendador recupera tarefas que ficaram sem despacho e ingestões sem retorno.
6. Validar variantes, duração, áudio, legenda, sincronismo, arte e disponibilidade efetiva. Marcar a versão como tecnicamente pronta somente quando atender ao perfil exigido. Encaminhar à revisão editorial.

### 8.3 Eventos e falhas

Quando existir ID estável de evento, impor unicidade por provedor, conta, ambiente e evento. Se houver apenas ID de vídeo, registrar cada recepção e reconciliar o estado da versão junto ao provedor. Deduplicar o efeito por ingestão, versão e transição correspondente. O mesmo vídeo pode originar várias atualizações legítimas.

O [Cloudflare Stream](https://developers.cloudflare.com/stream/manage-video-library/using-webhooks/) distingue a disponibilidade inicial do processamento completo. O [Mux](https://www.mux.com/docs/core/listen-for-webhooks) prevê reentregas. A opção [after_commit](https://laravel.com/php/docs/13.x/queues#jobs-and-database-transactions) ordena o despacho em relação à transação. A tabela de tarefas pendentes cobre a interrupção entre commit e entrega à fila.

| Simulação | Resultado obrigatório |
|---|---|
| Assinatura inválida ou ambiente incorreto | Rejeitar sem mudança de estado e sem registrar o segredo. |
| Evento repetido ou fora de ordem | Aplicar cada efeito uma vez. Evitar regressão de estado por informação antiga. |
| Retorno perdido | Reconciliação agendada encontra a tentativa e consulta seu estado. |
| Redis indisponível após confirmação | A tarefa permanece recuperável no PostgreSQL e é executada ao restabelecer a fila. |
| Vídeo substituído ou direito revogado | Evento tardio fica no histórico da tentativa original e nunca reativa a versão. |
| Erro persistente | Limitar repetições, aumentar o intervalo entre elas, alertar e permitir reprocessamento auditado. |

## 9. Reprodução, cache e retirada

### 9.1 Player e distribuição

Selecionar HLS nativo quando suportado e hls.js quando compatível. Oferecer mensagem acessível quando nenhum modo estiver disponível. Validar o funcionamento com CSP ativa e [CORS](https://github.com/video-dev/hls.js#cors) nos manifestos, variantes, segmentos, chaves quando aplicáveis e legendas. Restringir conexões, imagens, mídia e workers aos destinos necessários.

Tratar o [clipe de destaque do protótipo](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/assets/cine.js#L187-L197) como versão independente. Se não houver autorização ou o visitante preferir menos movimento, manter arte estática permitida. Controlar pré-carregamento e medir o custo. Impedir que o Nginx ou o PHP entreguem os MP4 originais, inclusive em caminhos herdados.

| Ambiente | Cobertura mínima em M3 |
|---|---|
| Safari em iPhone real e Safari em macOS | Modo escolhido, gesto de início, tela cheia, áudio, retomada, legendas e expiração. |
| Chromium e Firefox em computador | HLS compatível, teclado, foco, avanço, adaptação de qualidade e seleção manual quando disponível. |
| Chrome em Android real | Toque, alteração de orientação, rede instável, pausa e retomada após interrupção. |
| Todos | Início até o primeiro quadro, falhas antes do início, troca de faixa disponível, sincronismo, renovação permitida, revogação, indisponibilidade do provedor e navegação após erro. |

Registrar versão do navegador, dispositivo, sistema, região, rede, modo efetivo e resultado. O WebKit automatizado complementa o ensaio em Safari real. Encerrar downloads, temporizadores e instância do player ao trocar a obra. Preservar a navegação do catálogo durante falha do VOD.

### 9.2 Política de cache

| Resposta | Tratamento | Invalidação |
|---|---|---|
| CSS e JavaScript versionados | Cache compartilhado de longa duração por conteúdo | Nova versão do recurso. |
| Obras, busca, detalhes e destaques | Compartilhar somente conteúdo anônimo com regras equivalentes. Variar por contexto autorizado ou evitar cache. | Mudança editorial, expiração, substituição ou retirada. Limitar validade à próxima expiração relevante. |
| Artes, trailers e legendas | Usar apenas versões elegíveis e controle compatível com o prazo de retirada. | Expurgar referências e bloquear o acesso à versão diretamente no serviço de entrega. |
| Painel, sessão, autorização e dados pessoais | Respostas privadas com `no-store` e sem cache compartilhado. | Invalidar sessão, privilégio ou permissão imediatamente após a decisão. |
| Manifestos e segmentos | Entrega pelo VOD, com autorização válida inclusive quando o conteúdo estiver em cache. | Conforme capacidade demonstrada do provedor e limite aprovado para a obra. |

Se o cache puder devolver material além do prazo autorizado, desativar esse compartilhamento. Testar duas sessões independentes e dois contextos de acesso. URLs temporárias controlam o acesso às requisições futuras. Elas não oferecem DRM nem impedem a captura de bytes já recebidos.

### 9.3 Procedimento de retirada

Antes da publicação, registrar por uso o prazo máximo de retirada da página e o prazo máximo para interromper novas entregas de mídia a sessões abertas. Definir a validade dos tokens conforme a menor janela aplicável, inclusive a data final da licença. Se o uso exigir interrupção imediata, o mecanismo de entrega precisa atender a essa condição. Prazo desconhecido ou incompatível bloqueia a publicação afetada.

1. **T0 — decisão confirmada.** Registrar em transação a revogação, o bloqueio de novas autorizações e renovações, a revisão afetada e as tarefas de retirada. Invalidar leituras de autorização antigas. Em vencimento programado, usar o instante final da vigência como limite.
2. **Catálogo.** Remover a exposição em páginas, resultados, contagens, destaques e listas. Recalcular séries e coleções, invalidar caches e impedir nova referência às versões retiradas.
3. **Distribuição.** Solicitar desativação de manifestos, segmentos futuros, imagens, clipes, legendas e derivados aplicáveis. Registrar confirmação, repetir falhas e alertar o responsável enquanto houver entrega pendente.
4. **Verificação.** Medir a primeira negativa a um novo visitante, a última resposta de mídia bem-sucedida após T0 a uma sessão anterior, a primeira negativa sustentada e a confirmação do fornecedor. Usar relógios sincronizados e registrar resolução da medição. Separar reprodução de conteúdo já armazenado no dispositivo de novas transferências.
5. **Encerramento.** Testar cache aquecido e falha transitória do fornecedor. Comparar os tempos com os limites registrados. Manter bloqueio e incidente aberto quando ultrapassar o prazo ou faltar evidência. Reabrir somente com nova aprovação explícita.

## 10. Origem, rede e disponibilidade funcional

A CDN e o firewall de aplicação web (WAF) protegem o acesso ao site. A origem deve receber tráfego web unicamente pelo caminho aprovado. Usar canal privado ou autenticação de origem vinculada à implantação, complementada pelas regras de rede do provedor e do host. Validar TLS até o destino. Manter administração de infraestrutura em canal separado e restrito.

- Definir hosts válidos, proxies confiáveis e os cabeçalhos que cada salto pode fornecer. Normalizar os dados usados em HTTPS, identificação de cliente e limites de requisição. Consultar [proxies no Laravel](https://laravel.com/php/docs/13.x/requests#configuring-trusted-proxies).
- Revisar a combinação efetiva de [portas do Docker e firewall](https://docs.docker.com/engine/network/packet-filtering-firewalls/), inclusive redes IPv4 e IPv6 utilizadas. Manter banco, Redis, PHP-FPM, depuração, Mailpit e Vite fora do acesso público.
- Se a borda usar Cloudflare, avaliar [autenticação de origem por zona ou hostname](https://developers.cloudflare.com/ssl/origin-configuration/authenticated-origin-pull/). Documentar renovação de certificados, contingência e responsável.
- Limitar login, MFA, busca, upload, emissão de acessos e webhooks conforme custo e perfil legítimo. Acompanhar recusas, erros, filas, consumo e capacidade do contrato de proteção volumétrica.

**Aceite em homologação própria.** Demonstrar a navegação e o webhook pelo caminho permitido, a recusa de ingresso web não autorizado e a privacidade dos serviços internos. Registrar configuração revisada e resultados sem segredos. Validar que perda de autorização bloqueia mídia protegida, indisponibilidade de estatísticas não interrompe reprodução e falha do cache não esgota o banco. Executar testes exclusivamente em ambientes autorizados.

## 11. Continuidade, recuperação e entrega de versões

### 11.1 Monitoramento e incidentes

Separar eventos de auditoria de logs operacionais. Registrar versão, rota normalizada, horário UTC, resultado, latência e identificador de correlação. Medir RPS, percentis p50, p95 e p99, erros 5xx, consumo de CPU e memória, conexões de banco, acertos de cache, idade da tarefa mais antiga, falhas de ingestão, retirada pendente, início de vídeo e interrupções. Evitar identificadores pessoais como rótulos de métricas.

Um incidente deve ter responsável, início, impacto, linha do tempo, evidências preservadas, medidas tomadas, validação do retorno e ação preventiva. Registrar causa somente com evidências. Em falha comum, priorizar restaurar o caminho funcional ou voltar à versão compatível. Em perda do ambiente, acionar o procedimento de desastre.

### 11.2 Metas propostas

| Indicador | Objetivo inicial | Como medir |
|---|---|---|
| Disponibilidade do catálogo | 99,9% por mês | Tempo disponível dividido pelo tempo observado, com sondas externas de listagem e ficha de controle. |
| HTTP dinâmico | p95 ≤ 500 ms | Medir pelo cliente de teste, por rota e no conjunto definido na seção 12, sem bytes de vídeo. |
| Início de vídeo | p95 ≤ 3 s | Do comando de reprodução ao primeiro quadro efetivamente exibido. Contar à parte tentativas sem quadro. |
| Erros de servidor | Menos de 0,5% | Respostas 5xx divididas pelo total de pedidos HTTP do cenário válido. Apurar também falhas de transporte, limites e recusas. |
| Perda de dados em desastre, RPO | Até 24 h | Diferença entre incidente e último registro consistente recuperado, com reconciliação de decisões críticas. |
| Tempo de recuperação, RTO | Até 4 h | Do início da interrupção até catálogo, controles de acesso e primeira reprodução válida restabelecidos. |

Para a primeira medição, considerar o mês inteiro, inclusive manutenção, sem exclusões retroativas. Proposta de sondagem a cada 30 segundos por dois pontos independentes. Confirmar falhas correlacionadas, contabilizar desde a primeira falha confirmada até a recuperação e registrar indisponibilidades regionais separadamente. Lacunas de monitoramento devem aparecer no relatório e impedem concluir a meta sem evidência complementar.

Em 30 dias, **99,9% permite 43 min 12 s de indisponibilidade**. Alertar ao consumir 25%, 50% e 75% do tempo permitido, além do alerta imediato de queda. Quatro horas de interrupção total resultariam em cerca de 99,44% no mês. O RTO estabelece o tempo máximo pretendido para recuperação após desastre. Para sustentar a meta mensal, medir a recuperação comum e decidir sobre redundância ou revisão formal do objetivo antes da oferta pública.

### 11.3 Cópias e ensaio de restauração

Manter cópias criptografadas e independentes do host para banco, originais autorizados, configurações, chaves recuperáveis e metadados de exportação. Dimensionar frequência e retenção para cumprir o RPO inclusive após falha de uma rotina. Monitorar a idade da última cópia válida. Proteger em repositório independente as decisões posteriores ao backup que possam impedir acesso, incluindo revogações de direitos e desativações de contas.

1. Usar ambiente isolado sem tráfego externo de usuários, envio de e-mails ou tarefas capazes de publicar conteúdo. Registrar o instante de início.
2. Recuperar configuração e chaves por procedimento restrito. Restaurar o banco, verificar integridade e localizar o último registro consistente. Conferir os originais pelos hashes e a capacidade de regenerar os derivados.
3. Reaplicar decisões posteriores, reconciliar ativos com o provedor e invalidar sessões, cache e credenciais temporárias antigas. Se faltar a sequência confiável de decisões, manter os recursos afetados bloqueados até revisão.
4. Testar uma conta desativada, uma obra revogada após o backup, uma versão substituída e uma obra válida. A conta desativada, a obra revogada e a versão antiga devem permanecer bloqueadas. A obra válida precisa iniciar com legenda.
5. Medir RPO e RTO reais, registrar falhas e responsável pela liberação. Repetir antes de M4, após mudanças relevantes e na periodicidade aprovada para operação.

### 11.4 Integração contínua e release

Em cada proposta de alteração, executar lint, análise estática, testes da aplicação, verificações do navegador, build Vite, migrações em base descartável, análise de dependências, licenças e imagens e inspeção do pacote público. Fixar ações externas por revisão imutável e conceder permissões mínimas. Separar resultados do protótipo, da aplicação integrada e do VOD. Cada tarefa deve ter critério de aceite, teste pertinente, atualização documental quando houver mudança de contrato e evidência revisada. Fazer merge somente após revisão e CI aprovada.

Gerar imagens rastreáveis e promover os mesmos digests entre homologação e produção. Ensaiar migrações compatíveis, backup, atualização única do esquema, troca controlada de aplicação e workers, reinício do agendador e teste funcional. Liberar produção após aprovação e monitorar erros, custos e reprodução.

Interromper o avanço diante de falha de autorização, exposição de material restrito ou regressão grave. Reverter para a imagem compatível anterior preservando decisões atuais de acesso. Se o esquema impedir a reversão de código, acionar a correção planejada ou recuperação isolada. Registrar o resultado e o tempo da reversão.

## 12. Capacidade, custo e teste de lançamento

### 12.1 Perfil inicial de homologação

O perfil abaixo é uma **proposta de ensaio**, sem autorização de gasto e sem promessa de tráfego suportado. Antes de executar, o responsável técnico e o responsável pelo orçamento devem registrar o ambiente, os limites e o custo máximo aceito. Começar em ambiente próprio com substituto local do provedor. Executar a etapa real de vídeo somente com conteúdo próprio ou autorizado, cotas conhecidas e permissão do serviço.

| Parâmetro | Referência proposta para a primeira rodada |
|---|---|
| Aplicação | Gerador separado em São Paulo, Brasil. Registrar região do servidor, perfil da VPS, versões, réplicas, base e quantidade de registros sintéticos. |
| Carga HTTP | Subir gradualmente de 1 a 10 requisições/s em 5 min, manter 10/s por 15 min e reduzir em 5 min. Limitar a 30 clientes simultâneos. Registrar carga atingida e pedidos não iniciados. |
| Distribuição no período estável | 40% catálogo, 25% detalhes, 15% busca, 10% página de reprodução e 10% autorização em serviço simulado. São 9.000 pedidos previstos em 15 min. |
| Cache | Uma rodada com início frio e outra pré-aquecida. Declarar como foi feito o aquecimento e medir a taxa efetiva por rota elegível, sem confundir cache do site e CDN de vídeo. |
| Vídeo real | Primeira amostra de 100 tentativas de início em lotes de até 5 simultâneos, 25 por ambiente da seção 9.1. Observar até 60 s de reprodução por início. Repetir se a amostra for insuficiente para concluir. |
| Rede do player | Perfil de referência proposto de 10 Mbps de download, 50 ms de latência de ida e volta e sem perda induzida. Separar rede instável e tentativas de recuperação. Registrar condições reais. |
| Falhas | Exercitar cache indisponível, atraso de fila, falha de autorização, interrupção de vídeo, recuperação e retirada de sessão ativa em cenários separados das medições normais. |
| Limite financeiro | Sem gasto externo autorizado por este plano. Registrar teto por ensaio, moeda, cota, responsável pela interrupção e forma de acompanhar consumo antes de usar serviço faturável. |

Para os 9.000 pedidos previstos, uma taxa estritamente inferior a 0,5% admite até **44 respostas 5xx** se todos os pedidos forem realizados. Não excluir tentativas com falha para melhorar percentis. Informar a base de cada cálculo, pedidos perdidos, recusas, tempo esgotado e quantidade sem primeiro quadro. Para o p95 de início, usar os inícios concluídos e reportar também a fração de tentativas bem-sucedidas. Toda falha de início no cenário nominal deve ser investigada antes do aceite.

Registrar espera da fila, uso de recursos, taxa de cache, custo total e custo por hora efetivamente assistida. Comparar com a seção 11.2 somente sob perfil aprovado. Parar se houver risco de perda de dados, violação de autorização, gasto sem medição confiável ou superação do limite contratado. Proposta de alertas financeiros em 50% e 80% do teto. Suspender novas execuções antes que o consumo acumulado e o já comprometido alcancem o teto. Considerar atraso do faturamento e pré-carregamento.

Amostra de registro para cada execução, a preencher com os dados observados e sem credenciais.

| Identificação | Carga e resultado | Decisão |
|---|---|---|
| Data, SHA, digests, ambiente e responsável | Perfil, duração, região, pedidos, p95, erros, inícios válidos, interrupções, fila e custo | Aprovado, reprovado ou inconclusivo, com motivo, link para evidência e próxima ação |

### 12.2 Projeções de escala

Para uma hora contínua, bitrate médio agregado de 4 Mbps e unidades decimais, a banda é o número de espectadores multiplicado por 4 Mbps. O volume em bytes equivale à banda em bits por segundo vezes 3.600, dividida por oito. A simulação abstrai sobrecarga, repetições e variação adaptativa.

| Espectadores simultâneos | Banda de vídeo | Transferência em 1 h | Entrega ilustrativa em 1 h |
|---:|---:|---:|---:|
| 1.000 | 4 Gbps | 1,8 TB | US$ 60 |
| 10.000 | 40 Gbps | 18 TB | US$ 600 |
| 100.000 | 400 Gbps | 180 TB | US$ 6.000 |
| 1.000.000 | 4 Tbps | 1,8 PB | US$ 60.000 |
| 5.000.000 | 20 Tbps | 9 PB | US$ 300.000 |

A coluna financeira usa somente o exemplo de [US$ 1 por mil minutos entregues no Cloudflare Stream](https://developers.cloudflare.com/stream/pricing/), com 60 minutos faturáveis por pessoa. Conferir a tarifa e as condições comerciais na contratação. Cache local, buffers, pré-carregamento e descontos podem alterar o resultado. Somar armazenamento, processamento, originais, CDN do site, aplicação, operação, suporte e tributos para obter o orçamento do projeto.

Um milhão de entradas em um minuto com uma autorização dinâmica por início exigiria em média **16.667 autorizações/s**. Se M5 introduzir progresso sincronizado a cada 120 s, um milhão de sessões produziria em média **8.333 atualizações/s** adicionais. No MVP, o progresso é local. Usar cenários separados para a aplicação e para a distribuição de vídeo.

### 12.3 Evolução condicionada a medições

1. Começar com o menor ambiente que cumpra os objetivos aprovados, mídia independente, monitoramento e recuperação externa.
2. Com saturação sustentada, medir consultas, conexões, cache, CPU, memória e fila. Ajustar o gargalo, repetir o ensaio e comparar custo por sessão.
3. Se necessário, separar workers, adotar banco gerenciado com alta disponibilidade, réplicas sem estado local, sessões compartilhadas e balanceamento. Verificar que uma réplica pode ser retirada sem perda indevida de sessão.
4. Para grandes picos, negociar capacidade e cobertura do VOD antes do evento. Avaliar múltiplos hosts, regiões, orquestração e recuperação regional somente com justificativa. Exigir comparação reproduzível antes de adotar Octane, serviços em Go, Kubernetes, Kafka ou busca externa.

## 13. Marcos e decisões pendentes

| Marco | Entrega | Condição para avançar |
|---|---|---|
| M0 · Fundação | Base preservada, inventário, Docker, CI, prova de destaques e contrato de leitura | CINE-001 concluída com A01–A03 e documentação reproduzível. |
| M1 · Web | Catálogo paginado com exemplos autorizados, Blade, Alpine CSP, busca e migração local | Regressão integrada de A02–A05, inclusive navegação, foco e persistência. |
| M2 · Editorial | Banco, painel, revisão por versão, MFA, Policies e auditoria | A05–A06 verificados. Contrato do provedor analisado para eventos e retirada. |
| M3 · Vídeo | Upload, processamento, player, legendas, retirada e reconciliação | A07–A09 comprovados em prova de conceito autorizada e com custo registrado. |
| M4 · Lançamento | Homologação, rede, segurança, desempenho, custo, backup e reversão | A10–A12 e regressão das etapas anteriores. Decisão explícita sobre a liberação. |
| M5 · Contas opcionais | Perfis, histórico e favoritos sincronizados | Aprovar privacidade, escolha do usuário, autorização, exportação, exclusão e nova capacidade de escrita. |
| M6 · Escala | Evolução de infraestrutura por gargalo observado | Demonstrar melhoria e custo em ensaio comparável. Iniciar medições pequenas já em M1–M4. |

M0 a M4 formam a sequência inicial. A equipe pode antecipar estudos e provas de risco mantendo as dependências de aceite. Cada decisão arquitetural deve registrar contexto, opções, escolha, consequências, responsável e condição de revisão. Estimar o calendário após confirmar inventário, disponibilidade da equipe e limites de fornecedores.

| Decisão ainda aberta | Responsável funcional | Prazo de decisão |
|---|---|---|
| SHA aprovado, versões exatas e compatibilidade | Engenharia | Antes de encerrar M0 |
| Inventário, substituição de artes e elegibilidade individual | Editorial e direitos | Antes de incluir cada material no respectivo ambiente |
| Fornecedor, contrato de eventos, limite de retirada e exportação | Engenharia e direitos | Avaliação em M0–M2 e validação obrigatória em M3 |
| Domínio, transição de origem, região e ambiente de produção | Produto e operação | Antes da migração pública, com ensaio em homologação |
| Dados coletados, prazos de retenção e descarte | Responsável por dados e operação | Antes de iniciar cada coleta |
| Limite financeiro, cotas e pessoa que pode interromper o ensaio | Orçamento e operação | Antes de qualquer teste faturável |
| Perfil de lançamento, metas finais, redundância e periodicidade de recuperação | Produto e operação | Antes do aceite de M4 |

## 14. Primeira entrega

**CINE-001 — Fundação reproduzível e preservação do protótipo**

O primeiro conjunto de alterações deve permitir revisão isolada. Manter a migração completa da interface para M1.

- [ ] Confirmar SHA de partida, criar branch e registrar diferenças em relação a `1d8e9e5`.
- [ ] Executar em local isolado os três testes de catálogo e seis de navegador do protótipo. Guardar resultados, versões e eventuais falhas originais.
- [ ] Entregar inventário reconciliado e relatório de exclusões. Revisar o conteúdo final das imagens de execução, do diretório público e dos pacotes gerados.
- [ ] Testar a seleção de destaques sem `farol` e com zero, um e vários itens. Preparar exemplos autorizados para busca sem acento, link direto, foco e favoritos.
- [ ] Especificar o contrato de leitura de M1. Registrar ADR-001 sobre Laravel, Blade, Alpine e Compose próprio, ADR-002 sobre mídia independente e ADR-003 sobre elegibilidade e segregação do acervo.
- [ ] Criar os arquivos da seção 4, fixar versões e registrar no README o processo para uma máquina limpa.
- [ ] Executar a inicialização duas vezes, preservando chave, sentinela, dados, dependências e migrações.
- [ ] Separar na CI a regressão estática da verificação Laravel pelo Nginx. Exigir uma resposta dinâmica da revisão esperada e provar que a indisponibilidade do aplicativo é detectada.
- [ ] Registrar as limitações de autorização, eventos e retirada que deverão orientar a escolha do VOD. Entregar a revisão e as evidências para o aceite de M0.

### Como distinguir as suítes

Para a referência histórica, seguir o README do SHA confirmado em uma cópia isolada. Usar o fluxo original de instalação e testes antes de introduzir o Laravel. Registrar também o resultado de cada grupo de testes, evitando somar duas vezes o mesmo caso.

```bash
npm ci
npx playwright install chromium
npm test
```

No novo projeto, o script integrado executará a suíte PHP em banco descartável e o Playwright com URL base explícita do Nginx. No perfil de teste, conferir a revisão da aplicação e um dado retornado dinamicamente pelo banco. Se a URL estiver ausente, se o alvo for o protótipo ou se o Laravel não responder, encerrar com erro. O teste negativo deve rodar apenas em ambiente efêmero isolado.

| Suíte | Alvo obrigatório | Evidência |
|---|---|---|
| Referência do protótipo | Servidor estático isolado da revisão original | Resultado dos [testes de catálogo](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/tests/catalog.test.cjs) e dos [testes Chromium](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/tests/browser.test.cjs). Manter a exceção legada somente como referência histórica. |
| Aplicação integrada | URL explícita do serviço Nginx do Compose, sem servidor estático alternativo | Em M0, validar resposta dinâmica do Laravel. Em M1, executar os seis comportamentos equivalentes com exemplos liberados e os novos casos. |
| Controle negativo | Ambiente descartável com PHP-FPM temporariamente indisponível | A verificação integrada precisa falhar pelo motivo esperado. Restabelecer o serviço e exigir aprovação na repetição. |
| VOD e operação | Homologação autorizada com mídia de teste | Evidências de reprodução, entrega, revogação, recuperação e consumo. |

A CI deve identificar SHA, ambiente, alvo sem credenciais, versões, horário, quantidade de testes executados, ignorados e falhos, além dos artefatos de evidência. Três testes originais dependem de `farol`. No novo ambiente, cobrir os mesmos comportamentos com uma ficha autorizada e validar separadamente a remoção do material pendente.

## 15. Matriz de aceite

Cada linha corresponde a um achado da auditoria. Os códigos de teste são identificadores propostos para a implementação. O responsável pela revisão deve associar resultado, data, SHA e evidência a cada caso. Registrar falhas e correções na própria tarefa e executar novamente após a alteração.

| Achado | Prioridade | Teste e marco | Critério para encerrar |
|---|---|---|---|
| A01 | Alta | T01 · M0 · §2 | Reconciliar 275 IDs na base examinada, explicar diferenças em outro SHA e impedir publicação por simples importação. |
| A02 | Alta | T02 · M0/M1 · §2 | Retirar um destaque durante a navegação, conferir zero, um e vários itens e demonstrar ausência de artes pendentes no pacote. |
| A03 | Alta | T03 · M0/M1 · §4 e §14 | Repetir a instalação sem perda, distinguir as suítes e demonstrar falha com Laravel indisponível. |
| A04 | Média | T04 · M1 · §6 | Validar fragmentos, histórico, foco, três chaves locais, conversão única, mudança de origem e conteúdo retirado. |
| A05 | Alta | T05 · M1/M2 · §6 e §7 | Mostrar texto editorial literalmente, recusar links indevidos e testar CSP ativa. Repetir com HLS em M3. |
| A06 | Alta | T06 · M2 · §5 e §7 | Exibir só o episódio autorizado, bloquear troca não revisada, resolver revogação concorrente e testar MFA, recuperação e perda de permissão. |
| A07 | Alta | T07 · M3 · §9 | Cronometrar retirada em acesso novo e sessão antiga, inclusive com cache e falha do VOD. Repetir após restauração em M4. |
| A08 | Alta | T08 · M3 · §8 | Processar eventos válidos uma única vez por efeito. Recuperar omissões e impedir reativação por evento antigo. |
| A09 | Média | T09 · M3 · §9 | Demonstrar HLS, WebVTT, destaque e falhas em dispositivos reais, sem MP4 de produção no servidor web. |
| A10 | Alta | T10 · M4 · §10 | Confirmar ingresso autorizado, recusa de conexão indevida, proxies restritos e serviços internos privados. |
| A11 | Alta | T11 · M4 · §11 | Medir disponibilidade e restauração separadamente, revalidar bloqueios e registrar perda de dados e tempo até reprodução válida. |
| A12 | Média | T12 · M4 · §7 e §12 | Anexar perfil aprovado, percentis, falhas, custo, retenção, descarte e matriz ASVS com evidências. |

**Condição de lançamento.** Os testes aplicáveis devem ter resultado verificável na revisão candidata. Resolver pendências que afetem direitos, autorização, integridade, recuperação ou orçamento antes de liberar o recurso. Qualquer limitação restante deve ter impacto, responsável, decisão documentada e data de revisão. A aprovação do documento, isoladamente, não autoriza publicação, contratação ou despesa.

## 16. Referências para implementação

- **Base do projeto** — [README e créditos](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/README.md), [navegação e player](https://github.com/otavio-esteves/Cine/blob/1d8e9e53948234285c36dba0a474981ac51f54c1/assets/cine.js) e auditoria técnica do Cine de 17/12/2026.
- **Laravel** — [suporte de versões](https://laravel.com/php/docs/13.x/releases), [implantação](https://laravel.com/php/docs/13.x/deployment), [Blade](https://laravel.com/php/docs/13.x/blade), [Fortify](https://laravel.com/php/docs/13.x/fortify) e [filas](https://laravel.com/php/docs/13.x/queues).
- **Ambientes** — [Compose em produção](https://docs.docker.com/compose/how-tos/production/), [ordem de inicialização](https://docs.docker.com/compose/how-tos/startup-order/), [segredos](https://docs.docker.com/compose/how-tos/use-secrets/) e [build em estágios](https://docs.docker.com/build/building/multi-stage/).
- **Interface e segurança** — [Alpine CSP](https://alpinejs.dev/advanced/csp), [orientação OWASP para saída segura](https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html), [ASVS](https://asvs.owasp.org/) e [WCAG 2.2](https://www.w3.org/TR/WCAG22/).
- **Vídeo** — [hls.js](https://github.com/video-dev/hls.js), [Cloudflare Stream](https://developers.cloudflare.com/stream/viewing-videos/securing-your-stream/), [Mux](https://www.mux.com/docs/pricing/overview), [Bunny Stream](https://bunny.net/stream/) e [AWS VOD](https://docs.aws.amazon.com/solutions/latest/video-on-demand-on-aws/architecture-overview.html).

**Próxima revisão — encerramento de M0.** Atualizar o SHA, as versões travadas, as contagens reconciliadas, os resultados das duas suítes, os registros de decisão e as limitações ainda abertas.

